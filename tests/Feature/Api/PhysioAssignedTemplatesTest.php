<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Models\TemplateField;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function assignedTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

/**
 * @return array{owner: User, case: Injury, session: WorkoutSession, caseUrl: string, sessionUrl: string, caseEntry: FormEntry, sessionEntry: FormEntry, required: TemplateField, optional: TemplateField}
 */
function assignedFixture(): array
{
    $owner = assignedTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subMonth()->toDateString()]);
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    $template = Template::query()->create([
        'user_id' => $owner->id, 'name' => 'Intake', 'desc' => null, 'type' => 'custom', 'status' => 'published',
        'applies_to_case' => true, 'applies_to_session' => true, 'is_default' => false, 'is_active' => true,
    ]);
    $required = TemplateField::query()->create([
        'template_id' => $template->id, 'label' => 'Complaint', 'field_key' => 'complaint',
        'type' => 'text', 'required' => true, 'order_indx' => 1,
    ]);
    $optional = TemplateField::query()->create([
        'template_id' => $template->id, 'label' => 'Side', 'field_key' => 'side',
        'type' => 'select', 'required' => false, 'option_json' => ['Left', 'Right'], 'order_indx' => 2,
    ]);
    $base = ['template_id' => $template->id, 'patient_user_id' => $patient->user_id, 'therapist_id' => $owner->id, 'assigned_at' => now()];
    $caseEntry = FormEntry::query()->create($base + ['injury_id' => $case->id]);
    $sessionEntry = FormEntry::query()->create($base + ['session_id' => $session->id]);
    $caseUrl = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id))
        .'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id));

    return [
        'owner' => $owner, 'case' => $case, 'session' => $session, 'caseUrl' => $caseUrl,
        'sessionUrl' => $caseUrl.'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id)),
        'caseEntry' => $caseEntry, 'sessionEntry' => $sessionEntry, 'required' => $required, 'optional' => $optional,
    ];
}

function assignedEntryUrl(string $base, FormEntry $entry): string
{
    return $base.'/templates/'.rawurlencode(EncryptedId::encode((int) $entry->id));
}

it('views, fills and deletes a case template', function (): void {
    $f = assignedFixture();
    $url = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs($f['owner']);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.name', 'Intake')
        ->assertJsonPath('data.filled', false)
        ->assertJsonPath('data.read_only', false)
        ->assertJsonPath('data.schema.pages.0.elements.0.title', 'Complaint')
        ->assertJsonStructure(['data' => ['filled_at', 'assigned_at', 'assigned_at_label', 'filled_at_label', 'schema', 'answers']]);

    $field = 'field_'.$f['required']->id;
    $this->putJson($url, ['answers' => [$field => 'Sore knee', 'field_'.$f['optional']->id => 'Left', 'field_99999' => 'ignored']])
        ->assertOk()->assertJsonPath('data.updated', true);

    expect(FormAnswer::query()->where('form_entry_id', $f['caseEntry']->id)->count())->toBe(2)
        ->and($f['caseEntry']->fresh()->filled_at)->not->toBeNull();

    $this->getJson($url)
        ->assertJsonPath('data.filled', true)
        ->assertJsonPath('data.answers.'.$field, 'Sore knee')
        ->assertJsonPath('data.answers.field_'.$f['optional']->id, 'Left')
        ->assertJsonPath('data.filled_at_label', $f['caseEntry']->fresh()->filled_at->format('M d, Y g:i A'));

    $this->putJson($url, ['answers' => [$field => 'Better', 'field_'.$f['optional']->id => '']])->assertOk();
    expect(FormAnswer::query()->where('form_entry_id', $f['caseEntry']->id)->count())->toBe(1);

    $this->deleteJson($url)->assertOk()->assertJsonPath('data.deleted', true);
    expect(FormEntry::query()->find($f['caseEntry']->id))->toBeNull();
});

it('saves when an optional field that was never answered is sent empty', function (): void {
    $f = assignedFixture();
    $url = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $this->actingAs($f['owner']);

    $this->putJson($url, ['answers' => ['field_'.$f['required']->id => 'Sore knee', 'field_'.$f['optional']->id => '']])
        ->assertOk()->assertJsonPath('data.updated', true);

    expect(FormAnswer::query()->where('form_entry_id', $f['caseEntry']->id)->pluck('template_field_id')->all())
        ->toBe([(int) $f['required']->id]);
});

it('views, fills and deletes a session template', function (): void {
    $f = assignedFixture();
    $url = assignedEntryUrl($f['sessionUrl'], $f['sessionEntry']);
    $this->actingAs($f['owner']);

    $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Intake');
    $this->putJson($url, ['answers' => ['field_'.$f['required']->id => 'Tight calf']])->assertOk();
    expect($f['sessionEntry']->fresh()->filled_at)->not->toBeNull();

    $this->deleteJson($url)->assertOk();
    expect(FormEntry::query()->find($f['sessionEntry']->id))->toBeNull();
});

it('reports field errors and saves nothing when an answer is invalid', function (): void {
    $f = assignedFixture();
    $url = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $this->actingAs($f['owner']);

    $this->putJson($url, ['answers' => ['field_'.$f['optional']->id => 'Left']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['answers.field_'.$f['required']->id]);
    $this->putJson($url, ['answers' => ['field_'.$f['required']->id => 'ok', 'field_'.$f['optional']->id => 'Middle']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['answers.field_'.$f['optional']->id]);
    $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['answers']);

    expect(FormAnswer::query()->where('form_entry_id', $f['caseEntry']->id)->count())->toBe(0)
        ->and($f['caseEntry']->fresh()->filled_at)->toBeNull();
});

it('hides assigned templates from another therapist and across contexts', function (): void {
    $f = assignedFixture();
    $caseUrl = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $sessionUrl = assignedEntryUrl($f['sessionUrl'], $f['sessionEntry']);

    $this->actingAs(assignedTherapist());
    $this->getJson($caseUrl)->assertForbidden();
    $this->putJson($caseUrl, ['answers' => []])->assertForbidden();
    $this->deleteJson($sessionUrl)->assertForbidden();

    $this->actingAs($f['owner']);
    $this->getJson(assignedEntryUrl($f['caseUrl'], $f['sessionEntry']))->assertNotFound();
    $this->getJson(assignedEntryUrl($f['sessionUrl'], $f['caseEntry']))->assertNotFound();
    $this->deleteJson(assignedEntryUrl($f['caseUrl'], $f['sessionEntry']))->assertNotFound();
    $this->getJson($f['caseUrl'].'/templates/garbage')->assertNotFound();

    $foreign = FormEntry::query()->create([
        'template_id' => $f['caseEntry']->template_id, 'patient_user_id' => $f['caseEntry']->patient_user_id,
        'therapist_id' => assignedTherapist()->id, 'injury_id' => $f['case']->id, 'assigned_at' => now(),
    ]);
    $this->getJson(assignedEntryUrl($f['caseUrl'], $foreign))->assertNotFound();

    expect(FormEntry::query()->whereKey([$f['caseEntry']->id, $f['sessionEntry']->id])->count())->toBe(2);
});

it('keeps view open and blocks fill and delete on a closed case', function (): void {
    $f = assignedFixture();
    $f['case']->forceFill(['status' => 'closed', 'end_date' => now()->toDateString()])->save();
    $caseUrl = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $sessionUrl = assignedEntryUrl($f['sessionUrl'], $f['sessionEntry']);
    $this->actingAs($f['owner']);

    $this->getJson($caseUrl)->assertOk()->assertJsonPath('data.read_only', true);
    $this->getJson($sessionUrl)->assertOk()->assertJsonPath('data.read_only', true);

    foreach ([$caseUrl, $sessionUrl] as $url) {
        $this->putJson($url, ['answers' => ['field_'.$f['required']->id => 'x']])
            ->assertUnprocessable()->assertJsonValidationErrors(['case']);
        $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors(['case']);
    }

    expect(FormEntry::query()->whereKey([$f['caseEntry']->id, $f['sessionEntry']->id])->count())->toBe(2)
        ->and(FormAnswer::query()->count())->toBe(0);
});

it('lists the assignment dates on the case and session rows', function (): void {
    $f = assignedFixture();
    $this->actingAs($f['owner']);

    $this->getJson($f['caseUrl'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['assessments' => [['id', 'name', 'filled', 'assigned_at_label', 'filled_at_label']]]]);
    $this->getJson($f['sessionUrl'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['templates' => [['id', 'name', 'filled', 'assigned_at_label', 'filled_at_label']]]]);
});

it('lists only session templates as assignable and refuses a case-only template on a session', function (): void {
    $f = assignedFixture();
    $caseOnly = Template::query()->create([
        'user_id' => $f['owner']->id, 'name' => 'Case only', 'desc' => null, 'type' => 'custom', 'status' => 'published',
        'applies_to_case' => true, 'applies_to_session' => false, 'is_default' => false, 'is_active' => true,
    ]);
    $this->actingAs($f['owner']);

    $names = collect($this->getJson($f['sessionUrl'])->assertOk()->json('data.assignable_templates'))->pluck('name')->all();
    expect($names)->toContain('Intake')->not->toContain('Case only');

    $this->getJson($f['caseUrl'])->assertOk();
    $this->postJson($f['sessionUrl'].'/templates', ['template_id' => EncryptedId::encode((int) $caseOnly->id)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['template_id']);
    $this->postJson($f['sessionUrl'].'/templates', ['template_id' => EncryptedId::encode(999999)])->assertNotFound();
});

it('rejects a nested answer with 422 and still saves a flat multiselect array', function (): void {
    $f = assignedFixture();
    $url = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $this->actingAs($f['owner']);
    $text = 'field_'.$f['required']->id;

    $this->putJson($url, ['answers' => [$text => [['x']]]])->assertUnprocessable()->assertJsonValidationErrors(['answers.'.$text]);
    $this->putJson($url, ['answers' => [$text => ['a' => ['b']]]])->assertUnprocessable()->assertJsonValidationErrors(['answers.'.$text]);
    $this->putJson($url, ['answers' => [$text => 'ok', 'field_'.$f['optional']->id => ['Left', ['Right']]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['answers.field_'.$f['optional']->id]);
    expect($f['caseEntry']->fresh()->filled_at)->toBeNull();

    $multi = TemplateField::query()->create([
        'template_id' => $f['required']->template_id, 'label' => 'Sides', 'field_key' => 'sides',
        'type' => 'multiselect', 'required' => false, 'option_json' => ['Left', 'Right'], 'order_indx' => 3,
    ]);
    $this->putJson($url, ['answers' => [$text => 'ok', 'field_'.$multi->id => ['Left']]])->assertOk();
});

it('round trips a grid through the fill action', function (array $cells, int $count): void {
    $f = assignedFixture();
    $f['required']->update(['type' => 'grid', 'required' => false, 'option_json' => [
        'rows' => [['key' => 'neck', 'label' => 'Neck'], ['key' => 'hip', 'label' => 'Hip']],
        'columns' => [['key' => 'left', 'label' => 'Left'], ['key' => 'right', 'label' => 'Right']],
        'input' => ['type' => 'number', 'min' => 0, 'max' => 360],
    ]]);
    $this->actingAs($f['owner']);
    $url = assignedEntryUrl($f['caseUrl'], $f['caseEntry']);
    $field = 'field_'.$f['required']->id;
    $result = $this->putJson($url, ['answers' => [$field => $cells]]);
    if ($count === 0) {
        $result->assertUnprocessable()->assertJsonValidationErrors('answers');
        expect($f['caseEntry']->fresh()->filled_at)->toBeNull();

        return;
    }
    $result->assertOk()->assertHeader('X-Saved-Values', (string) $count);
    $saved = $this->getJson($url)->assertOk()->assertJsonPath('data.filled', false)->json('data.answers.'.$field);
    foreach ($cells as $key => $row) {
        foreach ($row as $side => $number) {
            expect($saved[$key][$side] ?? null)->toBe($number === null ? null : (string) $number);
        }
    }
    $this->putJson($url, ['answers' => []])->assertUnprocessable();
    $this->getJson($url)->assertJsonPath('data.answers.'.$field, $saved);
    $this->putJson($url, ['answers' => [$field => $cells, 'field_'.$f['optional']->id => 'Left']])->assertOk();
    $this->getJson($url)->assertJsonPath('data.filled', true);
})->with([
    'full' => [['neck' => ['left' => 12, 'right' => 13], 'hip' => ['left' => 25, 'right' => 21]], 4],
    'partial' => [['hip' => ['left' => 70, 'right' => null]], 1],
    'zero' => [['neck' => ['right' => 0]], 1],
    'blank' => [['neck' => ['right' => null]], 0],
    'array' => [[], 0],
]);
