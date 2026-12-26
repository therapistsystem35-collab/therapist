<?php

declare(strict_types=1);

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\DTO\DocumentFileUsageSpec;
use App\Domains\Storage\DTO\DocumentUploadAudit;
use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\Support\DocumentFileUploader;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

it('hashes, reserves quota, persists, records usage, and audits', function (): void {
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

    $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

    $document = app(DocumentFileUploader::class)->upload(
        $file,
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: null,
            buildPath: static fn (string $extension): string => "therapists/{$therapist->id}/docs/new.{$extension}",
        ),
        function (string $storagePath, HashedUploadBytes $bytes) use ($therapist): PatientDocument {
            return PatientDocument::query()->create([
                'user_id' => $therapist->user_id,
                'uploaded_by' => $therapist->user_id,
                'file_path' => $storagePath,
                'file_name' => $bytes->originalName,
                'file_type' => $bytes->extension,
                'file_size' => $bytes->size,
                'formatted_file_size' => '100 B',
                'file_hash' => $bytes->hash,
            ]);
        },
        new DocumentFileUsageSpec(
            userId: (int) $therapist->user_id,
            sourceType: 'patient_document',
        ),
        new DocumentUploadAudit(
            action: AuditAction::PatientDocumentUploaded,
            context: ['patient_id' => 1],
        ),
    );

    expect($document)->toBeInstanceOf(PatientDocument::class)
        ->and(UploadGuard::hasReservationPending((int) $therapist->id))->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBeGreaterThan(0)
        ->and(DB::table('file_usage')->where('source_type', 'patient_document')->where('source_id', $document->id)->exists())
        ->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'patient.document_uploaded')->where('entity_id', $document->id)->exists())
        ->toBeTrue();
});

it('reuses a duplicate path from the resolver without putting a new object', function (): void {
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

    $existing = "therapists/{$therapist->id}/docs/existing.pdf";
    $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

    $document = app(DocumentFileUploader::class)->upload(
        $file,
        new DocumentUploadPlan(
            therapistProfileId: (int) $therapist->id,
            uploaderIsAdmin: false,
            uploadedBy: (int) $therapist->user_id,
            existingPath: null,
            buildPath: static fn (string $extension): string => "therapists/{$therapist->id}/docs/should-not-run.{$extension}",
        ),
        function (string $storagePath, HashedUploadBytes $bytes) use ($therapist): PatientDocument {
            return PatientDocument::query()->create([
                'user_id' => $therapist->user_id,
                'uploaded_by' => $therapist->user_id,
                'file_path' => $storagePath,
                'file_name' => $bytes->originalName,
                'file_type' => $bytes->extension,
                'file_size' => $bytes->size,
                'formatted_file_size' => '100 B',
                'file_hash' => $bytes->hash,
            ]);
        },
        new DocumentFileUsageSpec(
            userId: (int) $therapist->user_id,
            sourceType: 'patient_document',
        ),
        new DocumentUploadAudit(
            action: AuditAction::PatientDocumentUploaded,
            context: [],
        ),
        duplicatePathResolver: static fn (HashedUploadBytes $bytes): ?string => $existing,
    );

    expect($document->file_path)->toBe($existing)
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(500);
});
