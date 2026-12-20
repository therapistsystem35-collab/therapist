<?php

declare(strict_types=1);

use App\Domains\Exports\Support\PatientRecordExportLimits;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Templates\Models\FormEntry;
use App\Domains\Templates\Models\Template;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

require_once __DIR__.'/Support/PdfContractCases.php';

function patientRecordExportFixture(): array
{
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
        'status' => 'active',
    ]);
    $template = Template::query()->create([
        'therapist_id' => $therapist->id,
        'name' => 'Export form',
        'desc' => null,
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => false,
    ]);

    return compact('therapist', 'patientUser', 'patient', 'case', 'template');
}

it('loads only requested patient-record sections', function (): void {
    ['therapist' => $therapist, 'patientUser' => $patientUser, 'patient' => $patient, 'case' => $case, 'template' => $template] = patientRecordExportFixture();

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
    ]);

    FormEntry::query()->create([
        'template_id' => $template->id,
        'patient_user_id' => $patientUser->id,
        'injury_id' => $case->id,
        'session_id' => null,
        'therapist_id' => $therapist->id,
        'assigned_at' => now(),
        'filled_at' => now(),
    ]);

    $intake = app(ExportPatientRecordAction::class)->buildViewData($patient, [
        'personal_info',
        'medications',
    ], 'Tester');

    expect($intake['cases'])->toHaveCount(0)
        ->and($intake['formEntries'])->toHaveCount(0);

    $withCases = app(ExportPatientRecordAction::class)->buildViewData($patient, ['cases'], 'Tester');

    expect($withCases['cases'])->toHaveCount(1)
        ->and($withCases['cases']->first()->workoutSessions)->toHaveCount(1)
        ->and($withCases['formEntries'])->toHaveCount(0);

    $withNotes = app(ExportPatientRecordAction::class)->buildViewData($patient, ['notes'], 'Tester');

    expect($withNotes['cases'])->toHaveCount(0)
        ->and($withNotes['formEntries'])->toHaveCount(1);
});

it('soft-caps sessions per case and still renders the patient-record PDF', function (): void {
    ['therapist' => $therapist, 'patient' => $patient, 'case' => $case] = patientRecordExportFixture();

    $overLimit = PatientRecordExportLimits::MAX_SESSIONS_PER_CASE + 5;
    WorkoutSession::factory()
        ->count($overLimit)
        ->sequence(fn ($sequence): array => [
            'injury_id' => $case->id,
            'therapist_id' => $therapist->id,
            'session_date' => now()->subDays($overLimit - $sequence->index)->toDateString(),
        ])
        ->create();

    $data = app(ExportPatientRecordAction::class)->buildViewData($patient, ['cases'], 'Tester');
    $bytes = app(ExportPatientRecordAction::class)->execute($patient, ['cases'], 'Tester');

    expect($data['cases'])->toHaveCount(1)
        ->and($data['cases']->first()->workoutSessions)->toHaveCount(PatientRecordExportLimits::MAX_SESSIONS_PER_CASE)
        ->and($bytes)->not->toBe('')
        ->and(pdfLastRender()['props']['cases'][0]['sessions'])->toHaveCount(PatientRecordExportLimits::MAX_SESSIONS_PER_CASE);
});

it('soft-caps global notes form entries', function (): void {
    ['therapist' => $therapist, 'patientUser' => $patientUser, 'patient' => $patient, 'case' => $case, 'template' => $template] = patientRecordExportFixture();

    $overLimit = PatientRecordExportLimits::MAX_FORM_ENTRIES_NOTES + 3;
    for ($i = 0; $i < $overLimit; $i++) {
        FormEntry::query()->create([
            'template_id' => $template->id,
            'patient_user_id' => $patientUser->id,
            'injury_id' => $case->id,
            'session_id' => null,
            'therapist_id' => $therapist->id,
            'assigned_at' => now()->subMinutes($i),
            'filled_at' => now()->subMinutes($i),
        ]);
    }

    $data = app(ExportPatientRecordAction::class)->buildViewData($patient, ['notes'], 'Tester');

    expect($data['formEntries'])->toHaveCount(PatientRecordExportLimits::MAX_FORM_ENTRIES_NOTES)
        ->and($data['truncation']['notes_form_entries'])->toBeTrue();
});
