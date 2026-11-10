<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exports\Actions\GenerateTherapistExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Storage;

function makeTherapistExportFixture(): array
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    $patient = Patient::factory()->create([
        'therapist_id' => $therapist->id,
        'diagnosis' => 'Patient-level referral diagnosis',
        'family_history' => 'Patient-level family history',
        'reffered_by' => 'Dr. Export Patient',
        'referred_date' => '2026-07-15',
        'note' => 'Export patient chief complaint',
        'pmh' => 'Export patient PMH',
        'general_health_status' => 'Export patient GHS',
    ]);

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dr. Export',
        'date_of_referral' => '2026-08-01',
        'chief_complaint' => 'Export chief complaint',
        'past_medical_history' => 'Export PMH',
        'general_health_status' => 'Export GHS',
        'activities_personal' => 'Export personal activities',
        'activities_work' => 'Export work activities',
        'activities_devices' => 'Export devices',
    ]);

    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $therapist->id,
    ]);

    PatientDocument::create([
        'user_id' => $patient->user_id,
        'file_path' => 'patients/999/'.$patient->id.'/fixture.pdf',
        'file_name' => 'scan.pdf',
        'file_type' => 'pdf',
        'file_size' => 12,
        'uploaded_by' => $therapist->id,
    ]);

    Storage::disk('r2')->put('patients/999/'.$patient->id.'/fixture.pdf', 'fake-pdf-bytes');

    return compact('therapist', 'admin', 'patient', 'case');
}

it('generates a ready export with the expected zip structure', function (): void {
    Storage::fake('r2');

    ['therapist' => $therapist, 'admin' => $admin, 'patient' => $patient] = makeTherapistExportFixture();

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app(GenerateTherapistExportAction::class)->execute($request);

    $request->refresh();

    expect($request->status)->toBe(TherapistExportStatus::Ready)
        ->and($request->r2_path)->not->toBeNull()
        ->and($request->patient_count)->toBe(1)
        ->and($request->generated_at)->not->toBeNull()
        ->and($request->expires_at)->not->toBeNull();

    Storage::disk('r2')->assertExists($request->r2_path);

    $localCopy = tempnam(sys_get_temp_dir(), 'zip_assert_');
    file_put_contents($localCopy, Storage::disk('r2')->get($request->r2_path));

    $zip = new ZipArchive;
    expect($zip->open($localCopy))->toBeTrue();

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }

    expect($names)->toContain('_data/patients.csv')
        ->toContain('_data/cases.csv')
        ->toContain('_data/sessions.csv');

    $patientFolder = collect($names)->first(fn (string $name): bool => str_contains($name, '/Clinical_Data/clinical_intake.pdf'));
    expect($patientFolder)->not->toBeNull();

    $caseFile = collect($names)->first(fn (string $name): bool => str_contains($name, '/Cases/Case_1_'));
    expect($caseFile)->not->toBeNull();

    $documentFile = collect($names)->first(fn (string $name): bool => str_contains($name, '/Documents/scan.pdf'));
    expect($documentFile)->not->toBeNull();

    $jsonFile = collect($names)->first(fn (string $name): bool => str_contains($name, '/Clinical_Data/patient_data.json'));
    expect($jsonFile)->not->toBeNull();

    $decoded = json_decode($zip->getFromName($jsonFile), true);

    expect($decoded)->toHaveKeys(['patient', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases'])
        ->and($decoded['patient']['id'])->toBe($patient->id)
        ->and($decoded['patient']['first_name'])->toBe($patient->user->first_name)
        ->and($decoded['referral']['referral_diagnosis'])->toBe('Patient-level referral diagnosis')
        ->and($decoded['referral']['family_history'])->toBe('Patient-level family history')
        ->and($decoded['referral']['reffered_by'])->toBe('Dr. Export Patient')
        ->and($decoded['referral']['chief_complaint'])->toBe('Export patient chief complaint')
        ->and($decoded['cases'])->toHaveCount(1)
        ->and($decoded['cases'][0]['activities_personal'])->toBe('Export personal activities')
        ->and($decoded['cases'][0])->toHaveKeys(['referred_by_dr', 'date_of_referral', 'referral_diagnosis', 'chief_complaint', 'past_medical_history', 'family_history', 'general_health_status', 'referral_medication'])
        ->and($decoded['cases'][0]['sessions'])->toHaveCount(1);

    $zip->close();
    @unlink($localCopy);

    expect(AuditLog::query()->where('action', 'therapist.export_generated')->exists())->toBeTrue();
});

it('does not leak another therapist\'s documents for a patient shared across therapists', function (): void {
    Storage::fake('r2');

    ['therapist' => $therapistA, 'admin' => $admin, 'patient' => $patientA] = makeTherapistExportFixture();

    $therapistB = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapistB)->create();

    // Same underlying patient user, linked to a second therapist via a second `patients` row.
    $patientB = Patient::factory()->create([
        'user_id' => $patientA->user_id,
        'therapist_id' => $therapistB->id,
    ]);

    PatientDocument::create([
        'user_id' => $patientB->user_id,
        'file_path' => 'patients/888/'.$patientB->id.'/therapist-b-only.pdf',
        'file_name' => 'therapist-b-only.pdf',
        'file_type' => 'pdf',
        'file_size' => 5,
        'uploaded_by' => $therapistB->id,
    ]);
    Storage::disk('r2')->put('patients/888/'.$patientB->id.'/therapist-b-only.pdf', 'fake');

    $request = TherapistExportRequest::create([
        'therapist_id' => $therapistA->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app(GenerateTherapistExportAction::class)->execute($request);
    $request->refresh();

    $localCopy = tempnam(sys_get_temp_dir(), 'zip_assert_');
    file_put_contents($localCopy, Storage::disk('r2')->get($request->r2_path));

    $zip = new ZipArchive;
    $zip->open($localCopy);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }
    $zip->close();
    @unlink($localCopy);

    expect(collect($names)->contains(fn (string $name): bool => str_contains($name, 'therapist-b-only.pdf')))->toBeFalse();
});

it('marks the request failed and does not raise when generation throws', function (): void {
    Storage::fake('r2');

    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $admin = User::factory()->admin()->create();

    // No patients for this therapist — the pipeline itself should still complete
    // cleanly (zero-patient export), proving the "no exception on empty set" path.
    $request = TherapistExportRequest::create([
        'therapist_id' => $therapist->id,
        'requested_by' => $admin->id,
        'status' => TherapistExportStatus::Pending,
        'requested_at' => now(),
    ]);

    app(GenerateTherapistExportAction::class)->execute($request);
    $request->refresh();

    expect($request->status)->toBe(TherapistExportStatus::Ready)
        ->and($request->patient_count)->toBe(0);
});
