<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\UploadInjuryDocumentFileAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentFileData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Actions\DeleteTherapistAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('audits therapist.deleted when an admin deletes a therapist', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $profile = TherapistProfile::factory()->create();

    $this->actingAs($admin);

    app(DeleteTherapistAction::class)->execute((int) $profile->id);

    expect(AuditLog::query()
        ->where('action', 'therapist.deleted')
        ->where('entity_id', $profile->id)
        ->exists())->toBeTrue();
});

it('audits patient.document_uploaded when a therapist uploads a patient document', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $this->actingAs($therapist->user);

    $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

    app(UploadPatientDocumentFileAction::class)->execute(
        $file,
        (int) $therapist->id,
        (int) $patient->id,
        'MRI',
        (int) $therapist->user_id,
    );

    expect(AuditLog::query()
        ->where('action', 'patient.document_uploaded')
        ->exists())->toBeTrue();
});

it('audits injury.document_uploaded when a therapist uploads a case document', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => (int) $patient->user_id,
        'therapist_id' => (int) $therapist->user_id,
    ]);

    $this->actingAs($therapist->user);

    $file = UploadedFile::fake()->create('report.pdf', 100, 'application/pdf');

    app(UploadInjuryDocumentFileAction::class)->execute(
        new UploadInjuryDocumentFileData(
            injuryId: (int) $injury->id,
            uploadedBy: (int) $therapist->user_id,
            file: $file,
            category: 'imaging',
        ),
    );

    expect(AuditLog::query()
        ->where('action', 'injury.document_uploaded')
        ->exists())->toBeTrue();
});
