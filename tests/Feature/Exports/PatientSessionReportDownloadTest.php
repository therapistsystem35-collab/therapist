<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PdfContractCases.php';

function sessionReportTherapist(): array
{
    $user = User::factory()->therapist()->create();
    $profile = TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);

    return ['user' => $user, 'profile' => $profile];
}

function sessionReportPatient(TherapistProfile $profile, array $overrides = []): array
{
    $patientUser = User::factory()->patient()->create(['is_active' => true]);
    $patient = Patient::factory()->create(array_merge([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Approved->value,
    ], $overrides));

    return ['user' => $patientUser, 'patient' => $patient];
}

it('queues a session report via the direct export route', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = sessionReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
        'duration_minutes' => 45,
    ]);

    $this->actingAs($patientUser);

    $this->get(route('patient.exports.session', EncryptedId::encode($session->id)))
        ->assertRedirect();

    expect(PatientExportRequest::query()
        ->where('patient_user_id', $patientUser->id)
        ->exists())->toBeTrue();
});

it('rejects download for a session outside the viewer approved relationships', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['user' => $ownerUser, 'patient' => $ownerPatient] = sessionReportPatient($profile);
    ['user' => $otherUser, 'patient' => $otherPatient] = sessionReportPatient($profile);

    $ownerCase = Injury::factory()->forPatient($ownerPatient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $ownerCase->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $otherCase = Injury::factory()->forPatient($otherPatient)->create();

    $this->actingAs($otherUser);

    $this->get(route('patient.exports.session', EncryptedId::encode($session->id)))
        ->assertForbidden();
});

it('rejects download for pending or declined relationships', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();

    $pendingUser = User::factory()->patient()->create(['is_active' => true]);
    $pendingPatient = Patient::factory()->create([
        'user_id' => $pendingUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
    ]);
    $pendingCase = Injury::factory()->forPatient($pendingPatient)->create();
    $pendingSession = WorkoutSession::query()->create([
        'injury_id' => $pendingCase->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $declinedUser = User::factory()->patient()->create(['is_active' => true]);
    $declinedPatient = Patient::factory()->create([
        'user_id' => $declinedUser->id,
        'therapist_id' => $profile->user_id,
        'reports_access_status' => PatientReportsAccessStatus::Declined->value,
    ]);
    $declinedCase = Injury::factory()->forPatient($declinedPatient)->create();
    $declinedSession = WorkoutSession::query()->create([
        'injury_id' => $declinedCase->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $this->actingAs($pendingUser);

    $this->get(route('patient.exports.session', EncryptedId::encode($pendingSession->id)))
        ->assertForbidden();

    $this->actingAs($declinedUser);

    $this->get(route('patient.exports.session', EncryptedId::encode($declinedSession->id)))
        ->assertForbidden();
});

it('writes an audit log when a session report export is queued', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = sessionReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $this->actingAs($patientUser)
        ->get(route('patient.exports.session', EncryptedId::encode($session->id)))
        ->assertRedirect();

    expect(AuditLog::query()
        ->where('action', 'patient.export_requested')
        ->where('user_id', $patientUser->id)
        ->exists())->toBeTrue();
});

it('renders a session PDF with exercises and pain values via the render action', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['patient' => $patient] = sessionReportPatient($profile);

    $profile->update([
        'clinic_address' => '123 Clinic Road',
        'license_nb' => 'PT-9988',
    ]);

    $case = Injury::factory()->forPatient($patient)->create(['title' => 'Tinker Case Title']);

    WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-05-01',
    ]);

    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => '2026-06-01',
        'pain_level_before' => 7,
        'pain_level_after' => 4,
        'duration_minutes' => 50,
        'notes' => 'Tinker therapist note content',
    ]);

    $exercise = Exercise::query()->create([
        'name' => 'Tinker Quad Set',
        'desc' => null,
        'instructions' => null,
        'target_munscle' => null,
        'body_area' => 'knee',
        'difficulety_klevel' => 'beginner',
        'equipment_needed' => null,
        'user_id' => $therapistUser->id,
        'is_active' => true,
        'is_default' => false,
    ]);

    SessionExercise::query()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
        'sets' => 3,
        'reps' => 12,
        'duration_seconds' => 90,
        'eequipment' => 'Resistance band',
        'notes' => 'Slow tempo',
    ]);

    // The labels, "50 min", "7/10" and the rest are written by resources/js/print/PatientSessionReport.tsx
    // (resources/js/renderer/registry/print-patient-session-report.test.ts).
    $bytes = app(RenderPatientSessionReportAction::class)->execute($session->fresh());
    $render = pdfLastRender();

    expect($bytes)->toStartWith('%PDF-')
        ->and($render['template'])->toBe('patient-session-report')
        ->and($render['props'])->toMatchArray([
            'sessionNumber' => 2,
            'totalSessions' => 2,
            'caseTitle' => 'Tinker Case Title',
            'durationMinutes' => 50,
            'painBefore' => 7,
            'painAfter' => 4,
            'note' => 'Tinker therapist note content',
        ])
        ->and($render['props']['therapist']['license'])->toBe('PT-9988')
        ->and($render['props']['exercises'][0])->toMatchArray(['name' => 'Tinker Quad Set', 'equipment' => 'Resistance band']);
});

it('renders null pain values without zero placeholders in the PDF', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['patient' => $patient] = sessionReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
        'pain_level_before' => null,
        'pain_level_after' => null,
    ]);

    app(RenderPatientSessionReportAction::class)->execute($session);

    // A null level prints a dash, never 0/10 (print-patient-session-report.test.ts).
    expect(pdfLastRender()['props'])->toMatchArray(['painBefore' => null, 'painAfter' => null]);
});

it('renders a session with zero exercises without error', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['patient' => $patient] = sessionReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    app(RenderPatientSessionReportAction::class)->execute($session);

    // The empty line itself: print-patient-session-report.test.ts.
    expect(pdfLastRender()['props']['exercises'])->toBe([]);
});
