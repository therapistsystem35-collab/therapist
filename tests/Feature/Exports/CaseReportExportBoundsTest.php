<?php

declare(strict_types=1);

use App\Domains\Exports\Support\CaseReportExportLimits;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PdfContractCases.php';

it('bounds physio case report session hydration', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $patientUser = User::factory()->patient()->create();
    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);
    $case = Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'status' => 'open',
    ]);

    $overLimit = CaseReportExportLimits::MAX_SESSIONS + 5;
    for ($i = 0; $i < $overLimit; $i++) {
        WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'session_date' => now()->subDays($overLimit - $i)->toDateString(),
        ]);
    }

    $case = $case->fresh();
    $bytes = app(ExportCaseReportAction::class)->execute($patient->fresh(), $case, ['cases']);

    expect($case->workoutSessions)->toHaveCount(CaseReportExportLimits::MAX_SESSIONS)
        ->and($bytes)->not->toBe('')
        ->and(pdfLastRender()['props']['sessions'])->toHaveCount(CaseReportExportLimits::MAX_SESSIONS);
});

it('bounds patient-portal case report session hydration', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $patientUser = User::factory()->patient()->create();
    Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
    ]);
    $case = Injury::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->id,
        'status' => 'closed',
    ]);

    $overLimit = CaseReportExportLimits::MAX_SESSIONS + 3;
    for ($i = 0; $i < $overLimit; $i++) {
        WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'session_date' => now()->subDays($overLimit - $i)->toDateString(),
        ]);
    }

    $case = $case->fresh();
    $bytes = app(RenderPatientCaseReportAction::class)->execute($case);

    expect($case->workoutSessions)->toHaveCount(CaseReportExportLimits::MAX_SESSIONS)
        ->and($bytes)->not->toBe('')
        ->and(pdfLastRender()['props']['sessions'])->toHaveCount(CaseReportExportLimits::MAX_SESSIONS);
});
