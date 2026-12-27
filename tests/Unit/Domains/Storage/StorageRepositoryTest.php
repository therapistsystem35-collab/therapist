<?php

declare(strict_types=1);

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('reads used bytes from file_usage by therapist user id', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1500,
        'file_path' => 'patients/1/a.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 999999,
    ]);

    expect(app(StorageRepository::class)->getUsedBytes((int) $therapist->id))->toBe(1500);
});

it('counts files from file_usage in getFileCount', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1024,
        'file_path' => 'patients/1/a.pdf',
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 2048,
        'file_path' => 'cases/1/b.pdf',
    ]);

    expect(app(StorageRepository::class)->getFileCount((int) $therapist->id))->toBe(2);
});

it('calculates actual used bytes from file_usage independently of the recorded counter', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1000,
        'file_path' => 'patients/1/a.pdf',
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 500,
        'file_path' => 'cases/1/b.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 999999,
    ]);

    $repository = app(StorageRepository::class);

    expect($repository->calculateActualUsedBytes((int) $therapist->id))->toBe(1500)
        ->and($repository->getRecordedUsedBytes((int) $therapist->id))->toBe(999999)
        ->and($repository->getUsedBytes((int) $therapist->id))->toBe(1500);
});

it('reads recorded used bytes from therapist_profiles.storage_used_bytes', function (): void {
    $therapist = makeTherapistProfile();

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 4242,
    ]);

    expect(app(StorageRepository::class)->getRecordedUsedBytes((int) $therapist->id))->toBe(4242);
});

it('returns aggregate system stats from file_usage and therapist profile quotas', function (): void {
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    DB::table('therapist_profiles')->where('id', $therapistA->id)->update([
        'storage_used_bytes' => 999999999,
        'max_storage' => 5120,
    ]);

    DB::table('therapist_profiles')->where('id', $therapistB->id)->update([
        'storage_used_bytes' => 888888888,
        'max_storage' => 5120,
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapistA->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 5 * 1024 * 1024 * 1024,
        'file_path' => 'patients/1/a.pdf',
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapistB->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 4 * 1024 * 1024 * 1024,
        'file_path' => 'patients/1/b.pdf',
    ]);

    $stats = app(StorageRepository::class)->getSystemStats();

    expect($stats['total_therapists'])->toBeGreaterThanOrEqual(2)
        ->and($stats['total_used_bytes'])->toBeGreaterThanOrEqual(9 * 1024 * 1024 * 1024)
        ->and($stats['at_limit_count'])->toBeGreaterThanOrEqual(1);
});

it('lists therapists ordered by file_usage used_percent descending', function (): void {
    $low = makeTherapistProfile();
    $high = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    DB::table('therapist_profiles')->where('id', $low->id)->update([
        'storage_used_bytes' => 999999999,
        'max_storage' => 5120,
    ]);

    DB::table('therapist_profiles')->where('id', $high->id)->update([
        'storage_used_bytes' => 1,
        'max_storage' => 5120,
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $low->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'low.pdf',
        'file_size' => 100 * 1024 * 1024,
        'file_path' => 'patients/1/low.pdf',
    ]);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $high->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'high.pdf',
        'file_size' => 4 * 1024 * 1024 * 1024,
        'file_path' => 'patients/1/high.pdf',
    ]);

    $rows = app(StorageRepository::class)
        ->listWithUsage('')
        ->keyBy(fn ($row): int => (int) $row->id);

    expect((float) $rows[(int) $high->id]->used_percent)
        ->toBeGreaterThan((float) $rows[(int) $low->id]->used_percent)
        ->and((int) $rows[(int) $high->id]->storage_used_bytes)->toBe(4 * 1024 * 1024 * 1024)
        ->and((int) $rows[(int) $low->id]->file_count)->toBe(1);
});

it('writes a reconciled total only while the counter still holds the value that was read', function (): void {
    $kept = makeTherapistProfile();
    $moved = makeTherapistProfile();
    DB::table('therapist_profiles')->where('id', $kept->id)->update(['storage_used_bytes' => 999]);
    // An upload reserved 100 more bytes after the reconcile read 999.
    DB::table('therapist_profiles')->where('id', $moved->id)->update(['storage_used_bytes' => 1099]);

    $written = app(StorageRepository::class)->compareAndSetUsedBytes([
        (int) $kept->id => ['expected' => 999, 'actual' => 2500],
        (int) $moved->id => ['expected' => 999, 'actual' => 2500],
    ]);

    expect($written)->toBe([(int) $kept->id])
        ->and((int) DB::table('therapist_profiles')->where('id', $kept->id)->value('storage_used_bytes'))->toBe(2500)
        ->and((int) DB::table('therapist_profiles')->where('id', $moved->id)->value('storage_used_bytes'))->toBe(1099);
});
