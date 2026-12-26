<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Models\WorkoutSession;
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
        ->assertJsonPath('data.title', 'Left ankle')
        ->assertJsonStructure(['data' => [
            'patient_id', 'case_id', 'patient_name', 'title', 'closed', 'status', 'status_label', 'injury_type', 'cause',
            'diagnose', 'severity', 'severity_label', 'body_area', 'injury_date', 'injury_date_label', 'end_date',
            'end_date_label', 'notes', 'discharge_summary', 'assessment_completed', 'body_areas', 'referral',
            'referral_form' => ['reffered_by', 'referred_date', 'note', 'pmh', 'family_history', 'general_health_status', 'referral_medication', 'diagnosis'],
            'activities' => [['label', 'value']],
            'activities_form' => ['personal', 'work', 'leisure', 'devices'],
            'pain_points', 'sessions', 'physical_exam' => ['inspection', 'palpation', 'rom_strength_recorded', 'has_any_data'],
            'assessments', 'assignable_templates',
            'links' => ['profile', 'documents', 'patients'],
            'brief_enabled',
            'usage' => ['used', 'limit', 'remaining', 'percent', 'enabled'],
        ]]);

    $this->putJson($url.'/notes', ['notes' => 'Swelling after the match'])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    expect($case->fresh()->notes)->toBe('Swelling after the match');

    $this->postJson($url.'/sessions', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['date']);

    $created = $this->postJson($url.'/sessions', [
        'date' => now()->toDateString(),
        'duration' => 45,
        'pain_before' => 6,
        'pain_after' => 3,
    ])->assertCreated()
        ->assertJsonStructure(['data' => ['id']]);

    $sessionId = (string) $created->json('data.id');
    $this->putJson($url.'/sessions/'.rawurlencode($sessionId).'/treatment', [
        'treatment' => 'Soft tissue work',
    ])->assertOk()
        ->assertJsonPath('data.updated', true);

    $this->putJson($url.'/sessions/'.rawurlencode($sessionId).'/notes', [
        'notes' => 'Warm up first',
        'feedback' => 'Felt better',
    ])->assertOk()
        ->assertJsonPath('data.updated', true);

    $this->getJson($url.'/sessions/'.rawurlencode($sessionId))
        ->assertOk()
        ->assertJsonPath('data.treatment', 'Soft tissue work')
        ->assertJsonPath('data.notes', 'Warm up first')
        ->assertJsonPath('data.feedback', 'Felt better')
        ->assertJsonPath('data.duration', 45);

    $this->putJson($url.'/pain-map', [
        'points' => [['x' => 0.4, 'y' => 0.6, 'severity' => 'moderate']],
    ])->assertOk()
        ->assertJsonPath('data.updated', true);

    $this->getJson($url)->assertOk()->assertJsonPath('data.pain_points.0.severity', 'moderate');

    $this->getJson($url.'/brief')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'status', 'failed_message', 'can_generate', 'generate_label', 'generate_busy_label', 'has_english',
            'has_arabic', 'sections_en', 'sections_ar', 'step_index', 'at_limit',
            'usage' => ['used', 'limit', 'remaining', 'percent', 'enabled'], 'history',
        ]]);

    $this->postJson($url.'/brief')->assertUnprocessable();
});

it('saves the title and start date from the case detail Edit case, and keeps them when not sent', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create([
        'title' => 'Left ankle',
        'injury_date' => now()->subDays(20)->toDateString(),
        'body_area' => 'Ankle',
    ]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);
    $info = ['status' => 'active', 'body_area' => 'Ankle'];

    $this->putJson($url.'/info', [...$info, 'title' => '  Right ankle  ', 'injury_date' => now()->subDays(5)->toDateString()])->assertOk();
    $case->refresh();
    expect($case->title)->toBe('Right ankle')
        ->and($case->injury_date?->toDateString())->toBe(now()->subDays(5)->toDateString());

    // A save without them (an older client) leaves both as they are.
    $this->putJson($url.'/info', [...$info, 'diagnose' => 'Sprain'])->assertOk();
    $case->refresh();
    expect($case->title)->toBe('Right ankle')
        ->and($case->injury_date?->toDateString())->toBe(now()->subDays(5)->toDateString())
        ->and($case->diagnose)->toBe('Sprain');

    $this->putJson($url.'/info', [...$info, 'title' => '', 'injury_date' => now()->addDay()->toDateString()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'injury_date']);
});

it('keeps the 422 field names of the case and session modals', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create(['injury_date' => now()->subDays(10)->toDateString()]);
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id, 'session_date' => now()->toDateString()]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);
    $sessionUrl = $url.'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id));
    $this->actingAs($owner);

    $this->putJson($url.'/info', [])->assertUnprocessable()->assertJsonValidationErrors(['status', 'body_area']);
    $this->putJson($url.'/notes', ['notes' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonValidationErrors(['notes']);
    $this->putJson($url.'/discharge', ['discharge_summary' => str_repeat('a', 5001)])->assertUnprocessable()->assertJsonValidationErrors(['discharge_summary']);
    $this->postJson($url.'/close', [])->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
    $this->postJson($url.'/close', ['end_date' => now()->subDays(20)->toDateString()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['end_date' => 'End date cannot be before the case start date.']);
    $this->putJson($url.'/pain-map', [])->assertUnprocessable()->assertJsonValidationErrors(['points']);
    $this->postJson($url.'/templates', [])->assertUnprocessable()->assertJsonValidationErrors(['template_id']);
    $this->deleteJson($url, ['confirm' => 'delete'])->assertUnprocessable()->assertJsonValidationErrors(['confirm']);
    $this->deleteJson($sessionUrl, [])->assertUnprocessable()->assertJsonValidationErrors(['confirm']);
    $this->postJson($sessionUrl.'/exercises', [])->assertUnprocessable()->assertJsonValidationErrors(['exercise_id']);
    $this->postJson($sessionUrl.'/payment', ['amount' => '0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount', 'transaction_date']);

    $this->postJson($url.'/close', ['end_date' => now()->toDateString()])->assertOk()->assertJsonPath('data.updated', true);
    $this->putJson($url.'/notes', ['notes' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['case']);
    $this->postJson($url.'/reopen')->assertOk()->assertJsonPath('data.updated', true);
    expect($case->fresh()->status)->toBe('active');
});

it('deletes a session and the case, and says where to go next', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);
    $this->actingAs($owner);

    $this->deleteJson($url.'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id)), ['confirm' => 'DELETE'])
        ->assertOk()
        ->assertJsonPath('data.deleted', true);

    $redirect = (string) $this->deleteJson($url, ['confirm' => 'DELETE'])
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->json('data.redirect');

    parse_str((string) parse_url($redirect, PHP_URL_QUERY), $query);
    expect($redirect)->toStartWith('/physio-dashboard/patients/profile?patient_id=')
        ->and($redirect)->toEndWith('#section-cases')
        ->and(EncryptedId::decode((string) $query['patient_id']))->toBe((int) $patient->id)
        ->and(Injury::query()->find($case->id))->toBeNull();
});

it('refuses every case and session write to another therapist', function (): void {
    $owner = caseDetailTherapist();
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    $url = caseDetailUrl((int) $patient->id, (int) $case->id);
    $sessionUrl = $url.'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id));
    $this->actingAs(caseDetailTherapist());

    $this->getJson($url.'/brief')->assertForbidden();
    $this->getJson($sessionUrl)->assertForbidden();
    $this->putJson($url.'/notes', ['notes' => 'x'])->assertForbidden();
    $this->postJson($url.'/close', ['end_date' => now()->toDateString()])->assertForbidden();
    $this->deleteJson($url, ['confirm' => 'DELETE'])->assertForbidden();
    $this->postJson($url.'/sessions', ['date' => now()->toDateString()])->assertForbidden();
    $this->putJson($sessionUrl.'/treatment', ['treatment' => 'x'])->assertForbidden();
    $this->putJson($sessionUrl.'/notes', ['notes' => 'x', 'feedback' => 'y'])->assertForbidden();

    expect($case->fresh())->not->toBeNull()
        ->and($session->fresh())->not->toBeNull();
});

it('creates a template and reopens the same questions', function (): void {
    $owner = caseDetailTherapist();
    $this->actingAs($owner);

    $this->getJson('/api/physio/templates/editor')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'read_only', 'can_save_draft', 'status', 'status_label', 'newTemplate_name', 'newTemplate_desc',
            'newTemplate_appliesToCase', 'newTemplate_appliesToSession', 'newTemplate_allowsRepeat', 'newTemplate_fields',
            'locked_field_ids', 'empty_field', 'type_options', 'option_types', 'scale_type', 'preview', 'links' => ['library'],
        ]])
        ->assertJsonPath('data.id', null);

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
        ->assertJsonPath('data.newTemplate_name', 'Ankle Check')
        ->assertJsonMissingPath('data.message');

    $id = (string) $saved->json('data.id');
    $this->getJson('/api/physio/templates/editor?template_id='.rawurlencode($id))
        ->assertOk()
        ->assertJsonPath('data.newTemplate_fields.0.label', 'Pain today');

    $other = caseDetailTherapist();
    $this->actingAs($other)->getJson('/api/physio/templates/editor?template_id='.rawurlencode($id))->assertNotFound();
    $this->actingAs(User::factory()->admin()->create())->getJson('/api/physio/templates/editor')->assertForbidden();
    $this->actingAs($owner);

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

it('previews unsaved editor rows without saving, leaving deactivated questions out', function (): void {
    $owner = caseDetailTherapist();
    $this->actingAs($owner);

    $this->postJson('/api/physio/templates/editor/preview', [
        'newTemplate_name' => 'Knee intake',
        'newTemplate_fields' => [
            ['label' => 'Where does it hurt?', 'type' => 'select', 'options' => ['Front', 'Back']],
            ['label' => '', 'type' => 'scale', 'scale_min' => 0, 'scale_max' => 10, 'scale_step' => 1],
            ['label' => 'Old question', 'type' => 'text', 'archived' => true],
        ],
    ])->assertOk()
        ->assertJsonPath('data.title', 'Knee intake')
        ->assertJsonCount(2, 'data.pages.0.elements')
        ->assertJsonPath('data.pages.0.elements.0.title', 'Where does it hurt?')
        ->assertJsonPath('data.pages.0.elements.1.title', 'Untitled question');

    expect(Template::query()->where('user_id', $owner->id)->exists())->toBeFalse();

    $this->postJson('/api/physio/templates/editor/preview', ['newTemplate_name' => 'X'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['newTemplate_fields']);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson('/api/physio/templates/editor/preview', ['newTemplate_fields' => []])
        ->assertForbidden();
});
