<?php

declare(strict_types=1);

use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Patient\Pages\CaseDetail;
use Livewire\Livewire;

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

it('returns a PDF download with correct headers for an approved patient', function (): void {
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

    $response = Livewire::test(CaseDetail::class, ['injuryId' => $case->id])
        ->instance()
        ->downloadSessionReport((int) $session->id);

    expect($response)->toBeInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))
        ->toContain('session-report-'.$session->id);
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

    Livewire::test(CaseDetail::class, ['injuryId' => $otherCase->id])
        ->call('downloadSessionReport', $session->id)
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

    $this->get('/patient-dashboard/case/' . $pendingCase->id)
        ->assertForbidden();

    $this->actingAs($declinedUser);

    $this->get('/patient-dashboard/case/' . $declinedCase->id)
        ->assertForbidden();
});

it('writes an audit log on successful download', function (): void {
    ['user' => $therapistUser, 'profile' => $profile] = sessionReportTherapist();
    ['user' => $patientUser, 'patient' => $patient] = sessionReportPatient($profile);

    $case = Injury::factory()->forPatient($patient)->create();
    $session = WorkoutSession::query()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapistUser->id,
        'session_date' => now()->toDateString(),
    ]);

    $this->actingAs($patientUser);

    Livewire::test(CaseDetail::class, ['injuryId' => $case->id])
        ->instance()
        ->downloadSessionReport((int) $session->id);

    expect(AuditLog::query()
        ->where('action', 'patient.session_report_downloaded')
        ->where('entity_id', $session->id)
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

    $pdf = app(RenderPatientSessionReportAction::class)->execute($session->fresh());
    $html = $pdf->getDomPDF()->outputHtml();

    expect($html)
        ->toContain('Session report')
        ->toContain('Session 2 of 2')
        ->toContain('Tinker Case Title')
        ->toContain('50 min')
        ->toContain('7/10')
        ->toContain('4/10')
        ->toContain('Completed')
        ->toContain('Tinker Quad Set')
        ->toContain('Resistance band')
        ->toContain('Tinker therapist note content')
        ->toContain('PT-9988');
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

    $html = app(RenderPatientSessionReportAction::class)
        ->execute($session)
        ->getDomPDF()
        ->outputHtml();

    expect($html)->not->toContain('0/10');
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

    $html = app(RenderPatientSessionReportAction::class)
        ->execute($session)
        ->getDomPDF()
        ->outputHtml();

    expect($html)->toContain('No exercises assigned for this session.');
});
