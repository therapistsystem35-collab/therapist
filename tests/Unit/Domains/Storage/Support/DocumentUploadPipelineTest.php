<?php

declare(strict_types=1);

use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Support\DocumentUploadPipeline;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

it('puts a new object, reserves quota, and clears the pending marker on success', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$therapist->id);

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->once()->andReturnTrue();
    $mockDisk->shouldReceive('delete')->never();

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $bytes = new HashedUploadBytes(
        contents: 'pdf-bytes',
        size: 100,
        hash: hash('sha256', 'pdf-bytes'),
        originalName: 'scan.pdf',
        extension: 'pdf',
    );

    $result = app(DocumentUploadPipeline::class)->run(
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: null,
            buildPath: static fn (string $extension): string => "therapists/{$therapist->id}/docs/new.{$extension}",
            previousStatus: 'ok',
            previousPercent: 0.0,
        ),
        $bytes,
        static fn (string $path, HashedUploadBytes $hashed): string => $path,
    );

    expect($result)->toBe("therapists/{$therapist->id}/docs/new.pdf")
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(100);
});

it('reuses an existing path without putting or reserving quota', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 500,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$therapist->id);

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->never();
    $mockDisk->shouldReceive('delete')->never();

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $bytes = new HashedUploadBytes(
        contents: 'pdf-bytes',
        size: 100,
        hash: hash('sha256', 'pdf-bytes'),
        originalName: 'scan.pdf',
        extension: 'pdf',
    );

    $existing = "therapists/{$therapist->id}/docs/existing.pdf";

    $result = app(DocumentUploadPipeline::class)->run(
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: $existing,
            buildPath: static fn (string $extension): string => "therapists/{$therapist->id}/docs/should-not-run.{$extension}",
            previousStatus: 'ok',
            previousPercent: 5.0,
        ),
        $bytes,
        static fn (string $path, HashedUploadBytes $hashed): string => $path,
    );

    expect($result)->toBe($existing)
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(500);
});

it('releases the reservation and deletes the new R2 object when persist fails', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$therapist->id);

    $storagePath = "therapists/{$therapist->id}/docs/orphan.pdf";

    $mockDisk = \Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->once()->with($storagePath, 'pdf-bytes', 'private')->andReturnTrue();
    $mockDisk->shouldReceive('delete')->once()->with($storagePath)->andReturnTrue();

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    $bytes = new HashedUploadBytes(
        contents: 'pdf-bytes',
        size: 100,
        hash: hash('sha256', 'pdf-bytes'),
        originalName: 'scan.pdf',
        extension: 'pdf',
    );

    expect(fn () => app(DocumentUploadPipeline::class)->run(
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: null,
            buildPath: static fn (string $extension): string => $storagePath,
            previousStatus: 'ok',
            previousPercent: 0.0,
        ),
        $bytes,
        static function (): never {
            throw new RuntimeException('persist failed');
        },
    ))->toThrow(RuntimeException::class, 'persist failed');

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(0)
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse();
});
