<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\DeletePatientDocumentAction;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Psr\Log\LoggerInterface;

it('deletes the R2 file when no other document shares the file_path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/unique.pdf';
    Storage::disk('r2')->put($path, 'content', 'private');

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 1024]);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'unique.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'file_hash' => hash('sha256', 'content'),
        'category' => null,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => (int) $document->id,
        'file_name' => 'unique.pdf',
        'file_size' => 1024,
        'file_path' => $path,
    ]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 1024, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 1024], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    Storage::disk('r2')->assertMissing($path);
    expect(PatientDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'patient_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) TherapistProfile::query()->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});

it('does not delete the R2 file when another therapists document shares the file_path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $otherTherapist = makeTherapistProfile();
    $otherPatient = makePatient((int) $otherTherapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/shared.pdf';
    Storage::disk('r2')->put($path, 'shared-content', 'private');

    $sharedAttributes = [
        'file_path' => $path,
        'file_type' => 'pdf',
        'file_size' => 512,
        'formatted_file_size' => '512 B',
        'file_hash' => hash('sha256', 'shared-content'),
        'category' => null,
    ];

    $first = PatientDocument::query()->create([
        ...$sharedAttributes,
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_name' => 'first.pdf',
    ]);

    $second = PatientDocument::query()->create([
        ...$sharedAttributes,
        'user_id' => $otherPatient->user_id,
        'uploaded_by' => $otherTherapist->user_id,
        'file_name' => 'second.pdf',
    ]);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $first->id,
        therapistProfileId: (int) $therapist->id,
    );

    Storage::disk('r2')->assertExists($path);
    expect(PatientDocument::query()->find($second->id))->not->toBeNull();
});

it('continues deleting the row and records an R2 deletion failure', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $path = 'patients/failure/delete-me.pdf';

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'delete-me.pdf',
        'file_type' => 'pdf',
        'file_size' => 128,
        'category' => null,
    ]);
    TherapistProfile::query()
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 512]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => (int) $document->id,
        'file_name' => 'delete-me.pdf',
        'file_size' => 128,
        'file_path' => $path,
    ]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 512, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 512], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->once()->with($path)->andReturnTrue();
    $disk->shouldReceive('delete')->once()->with($path)->andThrow(new RuntimeException(
        'Simulated R2 failure for patient@example.test',
    ));
    Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')
        ->once()
        ->with('storage.r2_delete_failed', Mockery::on(
            static fn (array $context): bool => ($context['path_hash'] ?? null) === hash('sha256', $path)
                && ($context['error'] ?? null) === 'Simulated R2 failure for p***@example.test',
        ));
    Log::shouldReceive('channel')->once()->with('logbull')->andReturn($logger);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect(PatientDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'patient_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) TherapistProfile::query()->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(384)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'storage.r2_delete_failed')
            ->where('entity_id', $document->id)
            ->exists())->toBeTrue();
});

it('decrements storage_used_bytes after deleting the R2 file', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $path = 'patients/'.$therapist->id.'/'.$patient->id.'/quota.pdf';
    Storage::disk('r2')->put($path, 'quota-content', 'private');

    TherapistProfile::query()
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 2048]);

    $document = PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'quota.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'file_hash' => hash('sha256', 'quota-content'),
        'category' => null,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => (int) $document->id,
        'file_name' => 'quota.pdf',
        'file_size' => 1024,
        'file_path' => $path,
    ]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 2048, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 2048], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    app(DeletePatientDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect((int) TherapistProfile::query()->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(1024)
        ->and(FileUsage::query()->where('source_type', 'patient_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});
