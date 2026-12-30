<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\IcfChart;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

function icfUrl(int $patientId, int $caseId, ?int $chartId = null): string
{
    $url = '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId))
        .'/cases/'.rawurlencode(EncryptedId::encode($caseId)).'/icf';

    return $chartId === null ? $url : $url.'/'.rawurlencode(EncryptedId::encode($chartId));
}

/** @return array{0: User, 1: Patient} */
function icfOwner(): array
{
    $owner = User::factory()->therapist()->create(['first_name' => 'Sam', 'middle_name' => null, 'last_name' => 'Hadi']);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);

    return [$owner, makePatient((int) $owner->id)];
}

/** A case with no field the chart could prefill from. */
function icfBareCase(Patient $patient, array $attributes = []): Injury
{
    $patient->user->forceFill(['date_of_birth' => null, 'gender' => null])->save();
    $patient->forceFill(['profession' => null, 'workplace' => null, 'marital_status' => null, 'nb_children' => null, 'educational_level' => null, 'insurance_provider' => null])->save();

    return Injury::factory()->forPatient($patient)->create(array_merge([
        'diagnose' => null, 'injury_type' => null, 'body_area' => null, 'cause' => null, 'chief_complaint' => null,
        'activities_personal' => null, 'activities_work' => null, 'activities_leisure' => null, 'activities_devices' => null,
        'referral_diagnosis' => null, 'past_medical_history' => null,
    ], $attributes));
}

function icfPayload(array $overrides = []): array
{
    return array_merge([
        'chart_date' => '2026-12-20',
        'title' => 'Initial',
        'notes' => '',
        'items' => [
            ['id' => 'i1', 'box' => 'health_condition', 'text' => 'Right TKR', 'qualifier' => null, 'polarity' => null, 'code' => null, 'source' => 'diagnose'],
            ['id' => 'i2', 'box' => 'activities', 'text' => ' Climbing stairs ', 'qualifier' => 4, 'polarity' => null, 'code' => 'd4551', 'source' => null],
            ['id' => 'i3', 'box' => 'environmental', 'text' => 'Third floor, no elevator', 'qualifier' => 3, 'polarity' => 'barrier', 'code' => 'e155', 'source' => null],
        ],
    ], $overrides);
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-31 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('rejects a guest and another therapist', function (): void {
    [, $patient] = icfOwner();
    $case = Injury::factory()->forPatient($patient)->create();
    $url = icfUrl((int) $patient->id, (int) $case->id);

    $this->getJson($url)->assertUnauthorized();

    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);
    $this->actingAs($other)->getJson($url)->assertForbidden();
    $this->actingAs($other)->postJson($url, icfPayload())->assertForbidden();
    expect(IcfChart::query()->count())->toBe(0);
});

it('answers an empty case with no charts and no sources', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);

    $this->actingAs($owner)->getJson(icfUrl((int) $patient->id, (int) $case->id))
        ->assertOk()
        ->assertExactJson(['data' => ['closed' => false, 'charts' => [], 'sources' => [], 'saved_id' => null]]);
});

it('lists the case fields a chart can prefill from', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient, ['diagnose' => 'Right TKR', 'activities_devices' => 'Walker']);

    $this->actingAs($owner)->getJson(icfUrl((int) $patient->id, (int) $case->id))
        ->assertOk()
        ->assertJsonPath('data.sources', [
            ['key' => 'diagnose', 'box' => 'health_condition', 'value' => 'Right TKR', 'count' => null],
            ['key' => 'activities_devices', 'box' => 'environmental', 'value' => 'Walker', 'count' => null],
        ]);
});

it('creates a chart, cleans its items and keeps them encrypted', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);

    $response = $this->actingAs($owner)->postJson(icfUrl((int) $patient->id, (int) $case->id), icfPayload(['notes' => ' Review in 6 weeks ']))
        ->assertOk()
        ->assertJsonCount(1, 'data.charts');

    $chart = $response->json('data.charts.0');
    expect($response->json('data.saved_id'))->toBe($chart['id'])
        ->and($chart['chart_date'])->toBe('2026-12-20')
        ->and($chart['title'])->toBe('Initial')
        ->and($chart['notes'])->toBe('Review in 6 weeks')
        ->and($chart['author_name'])->toBe('Sam Hadi')
        ->and($chart['items'])->toBe([
            ['id' => 'i1', 'box' => 'health_condition', 'text' => 'Right TKR', 'qualifier' => null, 'polarity' => null, 'code' => null, 'source' => 'diagnose'],
            ['id' => 'i2', 'box' => 'activities', 'text' => 'Climbing stairs', 'qualifier' => 4, 'polarity' => null, 'code' => 'd4551', 'source' => null],
            ['id' => 'i3', 'box' => 'environmental', 'text' => 'Third floor, no elevator', 'qualifier' => 3, 'polarity' => 'barrier', 'code' => 'e155', 'source' => null],
        ]);

    $row = DB::table('case_icf_charts')->first();
    expect($row->injury_id)->toBe($case->id)
        ->and($row->created_by)->toBe($owner->id)
        ->and($row->updated_by)->toBe($owner->id)
        ->and($row->items)->not->toContain('Climbing stairs')
        ->and($row->notes)->not->toContain('Review');
});

it('rejects items that break the ICF rules', function (array $item, string $error): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);

    $this->actingAs($owner)->postJson(icfUrl((int) $patient->id, (int) $case->id), icfPayload([
        'items' => [array_merge(['id' => 'x', 'box' => 'body', 'text' => 'Knee pain', 'qualifier' => null, 'polarity' => null, 'code' => null, 'source' => null], $item)],
    ]))->assertUnprocessable()->assertJsonValidationErrors([$error]);

    expect(IcfChart::query()->count())->toBe(0);
})->with([
    'a qualified health condition' => [['box' => 'health_condition', 'qualifier' => 2], 'items.0'],
    'a qualified personal factor' => [['box' => 'personal', 'qualifier' => 1], 'items.0'],
    'a body function as a facilitator' => [['polarity' => 'facilitator'], 'items.0'],
    'a qualifier above 4' => [['qualifier' => 5], 'items.0.qualifier'],
    'an unknown box' => [['box' => 'mood'], 'items.0.box'],
    'no text' => [['text' => ''], 'items.0.text'],
    'an unknown source' => [['source' => 'password'], 'items.0.source'],
    'an unknown polarity' => [['box' => 'environmental', 'polarity' => 'neutral'], 'items.0.polarity'],
    'an extra key' => [['extra' => 'x'], 'items.0'],
]);

it('rejects a chart dated in the future, a duplicate item id, and too many items', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);
    $url = icfUrl((int) $patient->id, (int) $case->id);
    $item = ['id' => 'same', 'box' => 'body', 'text' => 'Pain', 'qualifier' => 1, 'polarity' => null, 'code' => null, 'source' => null];

    $this->actingAs($owner)->postJson($url, icfPayload(['chart_date' => '2027-01-01']))->assertUnprocessable()->assertJsonValidationErrors(['chart_date']);
    $this->postJson($url, icfPayload(['items' => [$item, $item]]))->assertUnprocessable()->assertJsonValidationErrors(['items.0.id']);
    $many = array_map(static fn (int $n): array => array_merge($item, ['id' => "i{$n}"]), range(1, 201));
    $this->postJson($url, icfPayload(['items' => $many]))->assertUnprocessable()->assertJsonValidationErrors(['items']);
    $this->postJson($url, icfPayload(['items' => []]))->assertOk()->assertJsonPath('data.charts.0.items', []);
});

it('edits a chart and lists charts newest first', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);
    $url = icfUrl((int) $patient->id, (int) $case->id);

    $this->actingAs($owner)->postJson($url, icfPayload(['chart_date' => '2026-11-01', 'title' => 'Initial']))->assertOk();
    $this->postJson($url, icfPayload(['chart_date' => '2026-12-15', 'title' => 'Week 6']))->assertOk();
    $first = IcfChart::query()->where('title', 'Initial')->firstOrFail();

    $response = $this->putJson(icfUrl((int) $patient->id, (int) $case->id, $first->id), icfPayload([
        'chart_date' => '2026-11-02',
        'title' => '',
        'items' => [['id' => 'i2', 'box' => 'activities', 'text' => 'Climbing stairs', 'qualifier' => 1, 'polarity' => null, 'code' => null, 'source' => null]],
    ]))->assertOk();

    expect($response->json('data.charts.*.title'))->toBe(['Week 6', null])
        ->and($response->json('data.saved_id'))->toBe($response->json('data.charts.1.id'))
        ->and($response->json('data.charts.1.chart_date'))->toBe('2026-11-02')
        ->and($response->json('data.charts.1.items.0.qualifier'))->toBe(1)
        ->and(IcfChart::query()->count())->toBe(2);
});

it('deletes a chart, and never one of another case', function (): void {
    [$owner, $patient] = icfOwner();
    $case = icfBareCase($patient);
    $otherCase = Injury::factory()->forPatient($patient)->create();
    $chart = IcfChart::query()->create(['injury_id' => $case->id, 'chart_date' => '2026-12-01', 'items' => []]);

    $this->actingAs($owner)->deleteJson(icfUrl((int) $patient->id, (int) $otherCase->id, $chart->id))->assertNotFound();
    $this->putJson(icfUrl((int) $patient->id, (int) $otherCase->id, $chart->id), icfPayload())->assertNotFound();
    expect(IcfChart::query()->count())->toBe(1);

    $this->deleteJson(icfUrl((int) $patient->id, (int) $case->id, $chart->id))
        ->assertOk()
        ->assertJsonPath('data.charts', [])
        ->assertJsonPath('data.saved_id', null);
    expect(IcfChart::query()->count())->toBe(0);
});

it('keeps the charts of a closed case read-only', function (): void {
    [$owner, $patient] = icfOwner();
    $closed = Injury::factory()->forPatient($patient)->closed()->create();
    $chart = IcfChart::query()->create(['injury_id' => $closed->id, 'chart_date' => '2026-12-01', 'items' => []]);
    $url = icfUrl((int) $patient->id, (int) $closed->id);

    $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('data.closed', true)->assertJsonCount(1, 'data.charts');
    $this->postJson($url, icfPayload())->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->putJson(icfUrl((int) $patient->id, (int) $closed->id, $chart->id), icfPayload())->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->deleteJson(icfUrl((int) $patient->id, (int) $closed->id, $chart->id))->assertUnprocessable()->assertJsonValidationErrors(['case']);
    expect(IcfChart::query()->count())->toBe(1);
});

it('deletes the charts with their case', function (): void {
    [, $patient] = icfOwner();
    $case = icfBareCase($patient);
    IcfChart::query()->create(['injury_id' => $case->id, 'chart_date' => '2026-12-01', 'items' => []]);

    $case->delete();

    expect(IcfChart::query()->count())->toBe(0);
});
