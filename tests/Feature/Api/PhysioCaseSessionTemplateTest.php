<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function caseDetailTherapist(): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    return $therapist;
}

function caseDetailUrl(int $patientId, int $caseId): string
{
    return '/api/physio/patients/'.rawurlencode(EncryptedId::encode($patientId))
        .'/cases/'.rawurlencode(EncryptedId::encode($caseId));
}

it('hides a case from a guest and from another therapist', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Left ankle', 'injury_date' => now()->toDateString()]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);

    $this->getJson($url)->assertUnauthorized();

    $other = caseDetailTherapist();
    $this->actingAs($other)->getJson($url)->assertForbidden();
});

it('shows the case, saves notes, and adds a session', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Left ankle',
        'injury_date' => now()->toDateString(),
        'body_area' => 'Ankle',
    ]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonPath('title', 'Left ankle')
        ->assertJsonStructure(['sessions', 'pain_points', 'usage', 'assessments', 'links']);

    $this->putJson($url.'/notes', ['caseFieldEdit_notes' => 'Swelling after the match'])
        ->assertOk()
        ->assertJsonPath('data.message', 'Notes updated.');

    expect($case->fresh()->notes)->toBe('Swelling after the match');

    $this->postJson($url.'/sessions', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sessionForm_date']);

    $created = $this->postJson($url.'/sessions', [
        'sessionForm_date' => now()->toDateString(),
        'sessionForm_duration' => 45,
        'sessionForm_pain_before' => 6,
        'sessionForm_pain_after' => 3,
    ])->assertCreated()
        ->assertJsonPath('data.message', 'Session added successfully.');

    $sessionId = (string) $created->json('data.id');
    $this->putJson($url.'/sessions/'.rawurlencode($sessionId).'/treatment', [
        'sessionTreatmentDraft' => 'Soft tissue work',
    ])->assertOk()
        ->assertJsonPath('session.treatment', 'Soft tissue work');

    $this->putJson($url.'/pain-map', [
        'points' => [['x' => 0.4, 'y' => 0.6, 'severity' => 'moderate']],
    ])->assertOk()
        ->assertJsonPath('data.message', 'Pain map saved.');

    $this->getJson($url.'/brief')
        ->assertOk()
        ->assertJsonStructure(['status', 'usage', 'history', 'can_generate']);

    $this->postJson($url.'/brief')->assertUnprocessable();
});

it('creates a template and reopens the same questions', function (): void {
    $owner = caseDetailTherapist();
    $this->actingAs($owner);

    $this->getJson('/api/physio/templates/editor')->assertOk()->assertJsonPath('id', null);

    $saved = $this->postJson('/api/physio/templates/editor', [
        'publication' => 'draft',
        'newTemplate_name' => 'Ankle check',
        'newTemplate_desc' => 'First visit',
        'newTemplate_appliesToCase' => true,
        'newTemplate_appliesToSession' => false,
        'newTemplate_allowsRepeat' => true,
        'newTemplate_fields' => [[
            'id' => null,
            'uid' => 'field-1',
            'label' => 'Pain today',
            'type' => 'text',
            'required' => true,
            'options' => [],
            'scale_min' => 0,
            'scale_max' => 10,
            'scale_step' => 1,
            'grid_rows' => [],
            'grid_columns' => [],
            'grid_input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null],
        ]],
    ])->assertCreated()
        ->assertJsonPath('data.message', 'Draft saved.')
        ->assertJsonPath('template.newTemplate_name', 'Ankle Check');

    $id = (string) $saved->json('template.id');
    $this->getJson('/api/physio/templates/editor?template_id='.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('newTemplate_fields.0.label', 'Pain today');

    expect(Template::query()->where('name', 'Ankle Check')->where('user_id', $owner->id)->exists())->toBeTrue();

    $this->postJson('/api/physio/templates/editor', [
        'publication' => 'published',
        'newTemplate_name' => '',
        'newTemplate_appliesToCase' => false,
        'newTemplate_appliesToSession' => false,
        'newTemplate_allowsRepeat' => true,
        'newTemplate_fields' => [],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['newTemplate_name', 'newTemplate_fields']);
});
