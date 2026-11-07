<?php

declare(strict_types=1);

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\Support\EncryptedId;
use App\Domains\Exports\Enums\PhysioExportType;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * @return array{0: User, 1: App\Domains\Patients\Models\Patient, 2: Injury}
 */
function parityCase(): array
{
    $owner = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $owner->id]);
    $patient = makePatient((int) $owner->id);
    $case = Injury::factory()->forPatient($patient)->create();

    return [$owner, $patient, $case];
}

function parityOutsider(): User
{
    $other = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $other->id]);

    return $other;
}

function parityEncoded(int $id): string
{
    return rawurlencode(EncryptedId::encode($id));
}

function parityBrief(User $owner, App\Domains\Patients\Models\Patient $patient, Injury $case, CaseAgentBriefStatus $status, array $attributes = []): CaseAgentBrief
{
    return CaseAgentBrief::query()->create([
        'injury_id' => $case->id,
        'patient_id' => $patient->id,
        'therapist_id' => $owner->id,
        'status' => $status,
        'brief_sections' => ['en' => [['heading' => 'Summary', 'body' => 'Old text', 'lines' => []]], 'ar' => []],
        'preview' => 'Old text',
        ...$attributes,
    ]);
}

it('opens and removes an archived brief, for its own therapist only', function (): void {
    [$owner, $patient, $case] = parityCase();
    $brief = parityBrief($owner, $patient, $case, CaseAgentBriefStatus::Archived);
    $url = '/api/physio/patients/'.parityEncoded((int) $patient->id).'/cases/'.parityEncoded((int) $case->id).'/brief/history/'.parityEncoded((int) $brief->id);

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(parityOutsider())->getJson($url)->assertForbidden();
    $this->deleteJson($url)->assertForbidden();

    $this->actingAs($owner)->getJson($url)
        ->assertOk()
        ->assertJsonStructure(['data' => ['id', 'when', 'can_delete', 'sections' => [['heading', 'body', 'lines']]]])
        ->assertJsonPath('data.can_delete', true)
        ->assertJsonPath('data.sections.0.heading', 'Summary');

    $this->deleteJson($url)->assertOk()->assertJsonPath('data.deleted', true);
    expect($brief->fresh()->status)->toBe(CaseAgentBriefStatus::Discarded);
});

it('never removes the current brief', function (): void {
    [$owner, $patient, $case] = parityCase();
    $brief = parityBrief($owner, $patient, $case, CaseAgentBriefStatus::Ready);

    $this->actingAs($owner)
        ->deleteJson('/api/physio/patients/'.parityEncoded((int) $patient->id).'/cases/'.parityEncoded((int) $case->id).'/brief/history/'.parityEncoded((int) $brief->id))
        ->assertForbidden();

    expect($brief->fresh()->status)->toBe(CaseAgentBriefStatus::Ready);
});

it('compares the case with the current brief snapshot', function (): void {
    [$owner, $patient, $case] = parityCase();
    $url = '/api/physio/patients/'.parityEncoded((int) $patient->id).'/cases/'.parityEncoded((int) $case->id).'/brief/diff';

    $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('data.has_snapshot', false);

    parityBrief($owner, $patient, $case, CaseAgentBriefStatus::Ready, [
        'has_request_context' => true,
        'request_context' => ['case_id' => (int) $case->id, 'patient_id' => (int) $patient->id, 'case' => ['title' => 'Something older']],
    ]);

    $this->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.has_snapshot', true)
        ->assertJsonStructure(['data' => ['groups' => ['Case' => [['path', 'kind', 'before', 'after']]]]]);

    $this->actingAs(parityOutsider())->getJson($url)->assertForbidden();
});

it('queues the exercise program PDF and checks the whole ownership chain', function (): void {
    Queue::fake();
    [$owner, $patient, $case] = parityCase();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id]);
    $otherSession = WorkoutSession::factory()->create();
    $body = [
        'patient_id' => EncryptedId::encode((int) $patient->id),
        'case_id' => EncryptedId::encode((int) $case->id),
        'session_id' => EncryptedId::encode((int) $session->id),
    ];

    $this->actingAs(parityOutsider())->postJson('/physio-dashboard/exports/exercise-program', $body)->assertForbidden();
    $this->actingAs($owner)->postJson('/physio-dashboard/exports/exercise-program', [...$body, 'session_id' => EncryptedId::encode((int) $otherSession->id)])->assertForbidden();

    $this->postJson('/physio-dashboard/exports/exercise-program', $body)->assertOk()->assertJsonPath('status', 'queued');

    $request = PhysioExportRequest::query()->where('therapist_id', $owner->id)->sole();
    expect($request->export_type)->toBe(PhysioExportType::ExerciseProgramPdf)
        ->and((int) $request->payload['session_id'])->toBe((int) $session->id);
});

it('counts the session exercises that have no dose', function (): void {
    [$owner, $patient, $case] = parityCase();
    $session = WorkoutSession::factory()->create(['injury_id' => $case->id, 'therapist_id' => $owner->id]);
    SessionExercise::factory()->create(['session_id' => $session->id, 'sets' => null, 'reps' => null, 'weight' => null, 'duration_seconds' => null, 'times_per_day' => null, 'days_per_week' => null, 'side' => null]);

    $this->actingAs($owner)
        ->getJson('/api/physio/patients/'.parityEncoded((int) $patient->id).'/cases/'.parityEncoded((int) $case->id).'/sessions/'.parityEncoded((int) $session->id))
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'date', 'date_label', 'duration', 'pain_before', 'pain_after', 'progression', 'notes', 'feedback',
            'treatment', 'closed', 'exercises_without_dose', 'exercises' => [['id', 'name', 'sets', 'reps', 'notes']],
            'templates', 'payment' => ['total', 'count'],
        ]])
        ->assertJsonPath('data.exercises_without_dose', 1);
});

it('serves the case type-ahead lists to therapists only', function (): void {
    [$owner, $patient] = parityCase();

    $this->getJson('/api/physio/case-suggestions')->assertUnauthorized();
    $this->actingAs($patient->user)->getJson('/api/physio/case-suggestions')->assertForbidden();

    $data = $this->actingAs($owner)->getJson('/api/physio/case-suggestions')
        ->assertOk()
        ->assertJsonStructure(['data' => ['titles', 'causes', 'injury_types']])
        ->json('data');
    expect($data['titles'])->not->toBeEmpty()
        ->and($data['causes'])->not->toBeEmpty()
        ->and($data['injury_types'])->not->toBeEmpty();
});

it('saves the sleep pattern, validates it and refuses another therapist', function (): void {
    [$owner, $patient] = parityCase();
    $url = '/api/physio/patients/'.parityEncoded((int) $patient->id).'/sleep-pattern';

    $this->actingAs(parityOutsider())->putJson($url, ['sleepPatternForm' => 'x'])->assertForbidden();

    $this->actingAs($owner)->putJson($url, ['sleepPatternForm' => str_repeat('a', 5001)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sleepPatternForm']);

    $this->putJson($url, ['sleepPatternForm' => 'Wakes twice a night'])
        ->assertOk()
        ->assertJsonPath('data.sleep_pattern', 'Wakes twice a night');

    $this->getJson('/api/physio/patients/'.parityEncoded((int) $patient->id).'/medical-history')
        ->assertOk()
        ->assertJsonPath('data.sleep_pattern', 'Wakes twice a night');
});

it('resends a declined reports access request and refuses every other case', function (): void {
    [$owner, $patient] = parityCase();
    $patient->user->forceFill(['account_claimed_at' => now()])->save();
    $url = '/api/physio/patients/'.parityEncoded((int) $patient->id).'/reports-access/resend';

    $patient->forceFill(['reports_access_status' => PatientReportsAccessStatus::Pending->value])->save();
    $this->actingAs($owner)->postJson($url)->assertUnprocessable()->assertJsonValidationErrors(['reports_access']);

    $this->actingAs(parityOutsider())->postJson($url)->assertForbidden();

    $patient->forceFill(['reports_access_status' => PatientReportsAccessStatus::Declined->value])->save();
    $this->actingAs($owner)->getJson('/api/physio/patients/'.parityEncoded((int) $patient->id).'/subjective')
        ->assertOk()
        ->assertJsonPath('data.reports_access.label', 'Declined')
        ->assertJsonPath('data.reports_access.can_resend', true);

    $this->postJson($url)->assertOk()->assertJsonPath('data.sent', true);
    expect($patient->fresh()->reports_access_status)->toBe(PatientReportsAccessStatus::Pending);
});
