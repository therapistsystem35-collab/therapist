<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exports\Enums\PatientExportType;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * @param  array<string, mixed>  $patientOverrides
 * @return array{patientUser: User, patient: Patient}
 */
function patientCaseContext(array $patientOverrides = []): array
{
    $therapistUser = User::factory()->therapist()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'phone' => '+9617'.random_int(1000000, 9999999),
    ]);
    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapistUser->id]);

    $patientUser = User::factory()->patient()->create([
        'is_active' => true,
        'phone' => '+96170'.random_int(100000, 999999),
    ]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapistUser->id,
        'reports_access_status' => PatientReportsAccessStatus::Approved,
    ], $patientOverrides));

    return compact('patientUser', 'patient');
}

function patientCaseUrl(int $injuryId): string
{
    return '/api/patient/cases/'.rawurlencode(EncryptedId::encode($injuryId));
}

describe('patient case detail API', function (): void {
    it('returns 401 for guests and 403 for a therapist', function (): void {
        $this->getJson(patientCaseUrl(1))->assertUnauthorized();

        $this->actingAs(User::factory()->therapist()->create())
            ->getJson(patientCaseUrl(1))
            ->assertForbidden();
    });

    it('returns the case, its sessions, and the exercises for one of them', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientCaseContext();
        $case = Injury::factory()->forPatient($patient)->create([
            'title' => 'Left shoulder',
            'status' => 'active',
            'injury_date' => '2026-01-15',
        ]);
        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $patient->therapist_id,
            'session_date' => '2026-03-02',
            'duration_minutes' => 40,
            'pain_level_before' => 6,
            'pain_level_after' => 2,
            'notes' => 'Sore after',
        ]);
        $exercise = SessionExercise::factory()->create(['session_id' => $session->id]);

        $latest = $this->actingAs($patientUser)->getJson('/api/patient/home')->assertOk()
            ->json('data.relationships.0.latest');
        expect(EncryptedId::decode($latest['sessionId']))->toBe((int) $session->id)
            ->and(EncryptedId::decode($latest['caseId']))->toBe((int) $case->id);

        $response = $this->actingAs($patientUser)
            ->getJson(patientCaseUrl((int) $case->id))
            ->assertOk()
            ->assertJsonPath('data.case.title', 'Left shoulder')
            ->assertJsonPath('data.case.status', 'active')
            ->assertJsonPath('data.case.injuryDate', 'Jan 15, 2026')
            ->assertJsonPath('data.case.injuryDateIso', '2026-01-15')
            ->assertJsonPath('data.case.endDate', null)
            ->assertJsonPath('data.latestSession', 'Mar 2, 2026')
            ->assertJsonPath('data.latestSessionIso', '2026-03-02')
            ->assertJsonPath('data.therapist.name', 'Jane Doe')
            ->assertJsonPath('data.totalSessions', 1)
            ->assertJsonPath('data.capped', false)
            ->assertJsonPath('data.sessions.0.date', 'Mar 2, 2026')
            ->assertJsonPath('data.sessions.0.durationMinutes', 40)
            ->assertJsonPath('data.sessions.0.painDot', 'green')
            ->assertJsonPath('data.sessions.0.paid', false)
            ->assertJsonPath('data.pain.sessionsWithPainData', 1)
            ->assertJsonPath('data.pain.hasChart', false)
            ->assertJsonStructure(['data' => [
                'case' => ['title', 'status', 'injuryDate', 'injuryDateIso', 'endDate', 'endDateIso'],
                'therapist' => ['name', 'encryptedPatientId'],
                'totalSessions',
                'shownSessions',
                'capped',
                'latestSession',
                'latestSessionIso',
                'sessions' => [['encryptedId', 'ordinal', 'date', 'dateIso', 'durationMinutes', 'exercises', 'paid', 'painDot', 'viewPath']],
                'pain' => ['hasChart', 'points', 'totalSessions', 'sessionsWithPainData'],
            ]]);

        expect(EncryptedId::decode($response->json('data.sessions.0.encryptedId')))->toBe((int) $session->id)
            ->and(EncryptedId::decode($response->json('data.therapist.encryptedPatientId')))->toBe((int) $patient->id)
            ->and($response->json('data.sessions.0'))->not->toHaveKey('id');

        $this->actingAs($patientUser)
            ->getJson(patientCaseUrl((int) $case->id).'/sessions/'.rawurlencode(EncryptedId::encode((int) $session->id)).'/exercises')
            ->assertOk()
            ->assertJsonPath('data.date', 'Mar 2, 2026')
            ->assertJsonPath('data.notes', 'Sore after')
            ->assertJsonPath('data.exercises.0.name', $exercise->exercise->name)
            ->assertJsonPath('data.exercises.0.sets', $exercise->sets)
            ->assertJsonStructure(['data' => [
                'date',
                'notes',
                'feedback',
                'treatment',
                'exercises' => [['name', 'sets', 'reps', 'durationSeconds', 'weight', 'equipment', 'notes', 'videoUrl', 'documents']],
            ]]);

        $other = WorkoutSession::factory()->create();
        $this->actingAs($patientUser)
            ->getJson(patientCaseUrl((int) $case->id).'/sessions/'.rawurlencode(EncryptedId::encode((int) $other->id)).'/exercises')
            ->assertNotFound();
    });

    it('shows an on hold case as on hold, not closed, and offers no case report for it', function (): void {
        Queue::fake();
        ['patientUser' => $patientUser, 'patient' => $patient] = patientCaseContext();
        $case = Injury::factory()->forPatient($patient)->create(['status' => 'on_hold', 'injury_date' => '2026-01-15']);

        $this->actingAs($patientUser)
            ->getJson(patientCaseUrl((int) $case->id))
            ->assertOk()
            ->assertJsonPath('data.case.status', 'on_hold')
            ->assertJsonPath('data.case.injuryDate', 'Jan 15, 2026')
            ->assertJsonPath('data.case.injuryDateIso', '2026-01-15');

        $this->postJson('/api/patient/exports/case/'.rawurlencode(EncryptedId::encode((int) $case->id)))
            ->assertForbidden();
        expect(PatientExportRequest::query()->where('patient_user_id', $patientUser->id)->exists())->toBeFalse();
    });

    it('sends raw nulls, not English fallbacks, for an untitled closed case with no sessions', function (): void {
        ['patientUser' => $patientUser, 'patient' => $patient] = patientCaseContext();
        $case = Injury::factory()->forPatient($patient)->create([
            'title' => null,
            'status' => 'closed',
            'injury_date' => '2026-01-15',
            'end_date' => '2026-02-20',
        ]);

        $this->actingAs($patientUser)
            ->getJson(patientCaseUrl((int) $case->id))
            ->assertOk()
            ->assertJsonPath('data.case.title', null)
            ->assertJsonPath('data.case.status', 'closed')
            ->assertJsonPath('data.case.endDate', 'Feb 20, 2026')
            ->assertJsonPath('data.case.endDateIso', '2026-02-20')
            ->assertJsonPath('data.latestSession', null)
            ->assertJsonPath('data.latestSessionIso', null)
            ->assertJsonMissingPath('data.case.pageTitle')
            ->assertJsonMissingPath('data.case.subtitle');
    });

    it('refuses a case the viewer does not own and a missing document', function (): void {
        ['patientUser' => $patientUser] = patientCaseContext();
        ['patient' => $otherPatient] = patientCaseContext();
        $case = Injury::factory()->forPatient($otherPatient)->create();

        $this->actingAs($patientUser)->getJson(patientCaseUrl((int) $case->id))->assertForbidden();
        $this->actingAs($patientUser)->getJson('/api/patient/cases/not-an-id')->assertNotFound();

        ['patient' => $own] = patientCaseContext();
        $ownCase = Injury::factory()->forPatient($own)->create();
        $this->actingAs($own->user)
            ->postJson(patientCaseUrl((int) $ownCase->id).'/documents/'.rawurlencode(EncryptedId::encode(999999)).'/url', ['download' => true])
            ->assertNotFound();
    });

    it('returns a temporary URL for an exercise document on the case', function (): void {
        Storage::fake(PatientDocumentStorage::DISK);

        ['patientUser' => $patientUser, 'patient' => $patient] = patientCaseContext();
        $case = Injury::factory()->forPatient($patient)->create();
        $session = WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $patient->therapist_id,
            'session_date' => now()->toDateString(),
        ]);
        $exercise = Exercise::query()->create([
            'user_id' => $patient->therapist_id,
            'name' => 'Case attachment exercise',
            'desc' => null,
            'instructions' => null,
            'target_munscle' => 'glutes',
            'body_area' => 'lower_back',
            'difficulety_klevel' => 'beginner',
            'equipment_needed' => null,
            'is_active' => true,
            'is_default' => false,
        ]);
        SessionExercise::factory()->create([
            'session_id' => $session->id,
            'exercise_id' => $exercise->id,
        ]);
        $path = 'exercises/'.$patient->therapist_id.'/'.$exercise->id.'/note.pdf';
        Storage::disk(PatientDocumentStorage::DISK)->put($path, 'pdf-bytes');
        $document = ExerciseDocument::query()->create([
            'exercise_id' => $exercise->id,
            'file_path' => $path,
            'file_name' => 'note.pdf',
            'file_type' => 'pdf',
            'file_size' => 9,
            'formatted_file_size' => '9 B',
            'file_hash' => hash('sha256', 'pdf-bytes'),
            'category' => 'pdf',
            'uploaded_by' => $patient->therapist_id,
        ]);

        $response = $this->actingAs($patientUser)
            ->postJson(
                patientCaseUrl((int) $case->id).'/documents/'.rawurlencode(EncryptedId::encode((int) $document->id)).'/url',
                ['download' => true],
            )
            ->assertOk();

        expect($response->json('data.url'))->toBeString()->not->toBe('');
    });

    it('queues a closed case report and a session report, and blocks an active case', function (): void {
        Queue::fake();

        ['patientUser' => $patientUser, 'patient' => $patient] = patientCaseContext();
        $closed = Injury::factory()->forPatient($patient)->closed()->create([
            'report_generated_at' => now()->subDay(),
        ]);
        $active = Injury::factory()->forPatient($patient)->create(['status' => 'active']);
        ['patientUser' => $sessionUser, 'patient' => $sessionPatient] = patientCaseContext();
        $sessionCase = Injury::factory()->forPatient($sessionPatient)->closed()->create();
        $session = WorkoutSession::factory()->create([
            'injury_id' => $sessionCase->id,
            'therapist_id' => $sessionPatient->therapist_id,
            'session_date' => now()->toDateString(),
        ]);

        $this->actingAs($patientUser);

        $this->postJson('/api/patient/exports/case/'.rawurlencode(EncryptedId::encode((int) $closed->id)))
            ->assertStatus(202)
            ->assertJsonPath('data.queued', true)
            ->assertJsonPath('data.title', 'Preparing your PDF')
            ->assertJsonStructure(['data' => ['queued', 'title', 'message']]);

        $this->postJson('/api/patient/exports/case/'.rawurlencode(EncryptedId::encode((int) $closed->id)))
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        $this->postJson('/api/patient/exports/case/'.rawurlencode(EncryptedId::encode((int) $active->id)))
            ->assertForbidden();

        $this->postJson('/api/patient/exports/session/'.rawurlencode(EncryptedId::encode((int) $session->id)))
            ->assertForbidden();

        $this->actingAs($sessionUser)
            ->postJson('/api/patient/exports/session/'.rawurlencode(EncryptedId::encode((int) $session->id)))
            ->assertStatus(202);

        expect(PatientExportRequest::query()
            ->where('patient_user_id', $patientUser->id)
            ->where('export_type', PatientExportType::CaseReportPdf)
            ->exists())->toBeTrue()
            ->and(PatientExportRequest::query()
                ->where('patient_user_id', $sessionUser->id)
                ->where('export_type', PatientExportType::SessionReportPdf)
                ->exists())->toBeTrue();
    });
});
