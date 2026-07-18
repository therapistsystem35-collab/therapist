<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\UploadPatientDocumentFileAction;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('rolls storage_used_bytes back when R2 write fails after reservation', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    $patient = makePatient((int) $therapist->user_id);

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')
        ->once()
        ->andThrow(new RuntimeException('R2 write failed'));

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');
    $fileSize = (int) $file->getSize();
    if ($fileSize <= 0) {
        $fileSize = strlen((string) file_get_contents($file->getRealPath()));
    }

    expect(fn () => app(UploadPatientDocumentFileAction::class)->execute(
        $file,
        (int) $therapist->id,
        (int) $patient->id,
        'MRI',
        (int) $therapist->user_id,
    ))->toThrow(RuntimeException::class, 'R2 write failed');

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(0)
        ->and(PatientDocument::query()->where('user_id', $patient->user_id)->count())->toBe(0)
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse();
});

it('clears the pending reservation marker after a successful upload', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    $patient = makePatient((int) $therapist->user_id);

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->once()->andReturnTrue();

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

    $document = app(UploadPatientDocumentFileAction::class)->execute(
        $file,
        (int) $therapist->id,
        (int) $patient->id,
        'MRI',
        (int) $therapist->user_id,
    );

    expect($document)->toBeInstanceOf(PatientDocument::class)
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBeGreaterThan(0);
});
