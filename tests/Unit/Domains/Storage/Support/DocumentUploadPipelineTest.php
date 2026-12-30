<?php

declare(strict_types=1);

use App\Domains\Notifications\Models\Notification;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\RecordFileUsageData;
use App\Domains\Storage\Repositories\FileUsageRepository;
use App\Domains\Storage\Support\DocumentUploadPipeline;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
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

    $mockDisk = Mockery::mock(Filesystem::class);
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

    $mockDisk = Mockery::mock(Filesystem::class);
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

    $mockDisk = Mockery::mock(Filesystem::class);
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

it('keeps the stored object and the saved record when a notice after the commit fails', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 1,
        'storage_used_bytes' => 0,
    ])->saveQuietly();
    User::factory()->create(['role' => UserRole::Admin]);

    RateLimiter::clear('upload:therapist:'.$therapist->id);

    $storagePath = "therapists/{$therapist->id}/docs/kept.pdf";

    $mockDisk = Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->once()->andReturnTrue();
    $mockDisk->shouldReceive('delete')->never();

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    // The 80% notice is due (0% -> about 86% of 1 MB) and its inbox row cannot be written.
    Notification::creating(static function (): never {
        throw new RuntimeException('notification store down');
    });

    $bytes = new HashedUploadBytes(
        contents: 'pdf-bytes',
        size: 900_000,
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
            buildPath: static fn (string $extension): string => $storagePath,
            previousStatus: 'normal',
            previousPercent: 0.0,
        ),
        $bytes,
        static function (string $path, HashedUploadBytes $hashed) use ($therapist): string {
            app(FileUsageRepository::class)->record(new RecordFileUsageData(
                userId: (int) $therapist->user_id,
                uploadedBy: (int) $therapist->user_id,
                sourceType: 'patient_document',
                sourceId: 1,
                fileName: 'scan.pdf',
                fileSize: $hashed->size,
                filePath: $path,
            ));

            return $path;
        },
    );

    expect($result)->toBe($storagePath)
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(900_000);
});

it('reports a failed cleanup delete and still throws the error that stopped the upload', function (): void {
    $therapist = makeTherapistProfile();
    $therapist->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$therapist->id);

    $mockDisk = Mockery::mock(Filesystem::class);
    $mockDisk->shouldReceive('put')->once()->andReturnTrue();
    $mockDisk->shouldReceive('delete')->once()->andThrow(new RuntimeException('r2 down'));

    Storage::forgetDisk(PatientDocumentStorage::DISK);
    Storage::set(PatientDocumentStorage::DISK, $mockDisk);

    expect(fn () => app(DocumentUploadPipeline::class)->run(
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: null,
            buildPath: static fn (string $extension): string => "therapists/{$therapist->id}/docs/x.pdf",
            previousStatus: 'normal',
            previousPercent: 0.0,
        ),
        new HashedUploadBytes(contents: 'b', size: 100, hash: hash('sha256', 'b'), originalName: 'x.pdf', extension: 'pdf'),
        static function (): never {
            throw new RuntimeException('persist failed');
        },
    ))->toThrow(RuntimeException::class, 'persist failed');

    expect((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0);
});
