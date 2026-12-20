<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\FormAnswer;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Database\Seeders\PhysicalExamTemplateSeeder;
use Illuminate\Support\Carbon;

/**
 * @return array{owner: User, case: Injury, patientUserId: int, url: string, showUrl: string}
 */
function progressFixture(): array
{
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $base = '/api/physio/patients/'.rawurlencode(EncryptedId::encode((int) $patient->id))
        .'/cases/'.rawurlencode(EncryptedId::encode((int) $case->id));

    return ['owner' => $owner, 'case' => $case, 'patientUserId' => (int) $patient->user_id, 'url' => $base.'/progress', 'showUrl' => $base];
}

/**
 * Fills a ROM Assessment form of the case with the given raw answer string.
 *
 * @param  array<string, mixed>  $fx
 */
function progressRomEntry(array $fx, string $raw, string $filledAt): FormEntry
{
    $template = Template::query()->with('fields')->where('name', PhysicalExamSystemTemplates::ROM_NAME)->where('type', 'system')->firstOrFail();
    $entry = FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $fx['patientUserId'],
        'injury_id' => $fx['case']->id,
        'therapist_id' => $fx['owner']->id,
        'assigned_at' => Carbon::parse('2026-05-01 09:00:00'),
        'filled_at' => Carbon::parse($filledAt),
        'is_active' => true,
    ]);
    FormAnswer::query()->create([
        'form_entry_id' => $entry->id,
        'template_field_id' => $template->fields->firstWhere('field_key', PhysicalExamSystemTemplates::ROM_FIELD_KEY)->id,
        'value' => $raw,
    ]);

    return $entry;
}

it('returns the three series for the owner, unavailable and empty without the system templates', function (): void {
    $fx = progressFixture();

    $this->actingAs($fx['owner'])->getJson($fx['url'])
        ->assertOk()
        ->assertJsonStructure(['data' => ['pain', 'rom', 'strength']])
        ->assertJsonPath('data.rom.available', false)
        ->assertJsonPath('data.rom.entries', [])
        ->assertJsonPath('data.strength.available', false)
        ->assertJsonPath('data.strength.entries', []);

    $this->seed(PhysicalExamTemplateSeeder::class);

    $this->getJson($fx['url'])
        ->assertOk()
        ->assertJsonPath('data.rom.available', true)
        ->assertJsonPath('data.rom.template_name', PhysicalExamSystemTemplates::ROM_NAME)
        ->assertJsonPath('data.rom.entries', [])
        ->assertJsonPath('data.strength.available', true)
        ->assertJsonPath('data.strength.entries', []);
});

it('lists filled ROM forms oldest first with numbers and null gaps', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);
    $fx = progressFixture();
    progressRomEntry($fx, '{"neck":{"left":"80","right":"85.5"}}', '2026-05-20 10:00:00');
    progressRomEntry($fx, '{"neck":{"left":"70","right":""},"knee":{"left":"120"}}', '2026-05-10 10:00:00');

    $response = $this->actingAs($fx['owner'])->getJson($fx['url'])->assertOk();

    $response->assertJsonCount(2, 'data.rom.entries')
        ->assertJsonPath('data.rom.entries.0.date', '2026-05-10')
        ->assertJsonPath('data.rom.entries.1.date', '2026-05-20')
        ->assertJsonPath('data.rom.entries.0.values.neck.left', 70)
        ->assertJsonPath('data.rom.entries.0.values.neck.right', null)
        ->assertJsonPath('data.rom.entries.0.values.knee.left', 120)
        ->assertJsonPath('data.rom.entries.0.values.knee.right', null)
        ->assertJsonPath('data.rom.entries.1.values.neck.left', 80)
        ->assertJsonPath('data.rom.entries.1.values.neck.right', 85.5)
        ->assertJsonPath('data.rom.entries.1.values.shoulder.left', null);
});

it('turns a non-numeric answer into null, never 0', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);
    $fx = progressFixture();
    progressRomEntry($fx, 'Demo answer', '2026-05-10 10:00:00');
    progressRomEntry($fx, '{"neck":{"left":"abc","right":"0"}}', '2026-05-11 10:00:00');

    $response = $this->actingAs($fx['owner'])->getJson($fx['url'])->assertOk();

    $response->assertJsonPath('data.rom.entries.0.values.neck.left', null)
        ->assertJsonPath('data.rom.entries.0.values.neck.right', null)
        ->assertJsonPath('data.rom.entries.1.values.neck.left', null)
        ->assertJsonPath('data.rom.entries.1.values.neck.right', 0);
});

it('denies another therapist the same way the case detail does', function (): void {
    $fx = progressFixture();
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    $this->getJson($fx['url'])->assertUnauthorized();
    $this->actingAs($other)->getJson($fx['showUrl'])->assertForbidden();
    $this->getJson($fx['url'])->assertForbidden();
});

it('does not write anything', function (): void {
    $this->seed(PhysicalExamTemplateSeeder::class);
    $fx = progressFixture();
    progressRomEntry($fx, '{"neck":{"left":"80"}}', '2026-05-10 10:00:00');
    $before = [FormEntry::query()->count(), FormAnswer::query()->count()];

    $this->actingAs($fx['owner'])->getJson($fx['url'])->assertOk();

    expect([FormEntry::query()->count(), FormAnswer::query()->count()])->toBe($before);
});
