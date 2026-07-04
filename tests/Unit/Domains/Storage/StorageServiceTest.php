<?php

declare(strict_types=1);

use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;

it('caches file_usage totals for 60 seconds', function (): void {
    Cache::flush();

    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 4096,
        'file_path' => 'patients/1/a.pdf',
    ]);

    $service = app(IStorageService::class);
    $cacheKey = "therapist:{$therapist->id}:storage_used_bytes";

    expect(Cache::has($cacheKey))->toBeFalse();

    $stats = $service->getStats((int) $therapist->id);

    expect($stats['used_bytes'])->toBe(4096)
        ->and(Cache::has($cacheKey))->toBeTrue();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 8192,
        'file_path' => 'patients/1/b.pdf',
    ]);

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(4096);
});

it('returns fresh file_usage total after cache is invalidated', function (): void {
    Cache::flush();

    $therapist = makeTherapistProfile();
    $patientUser = User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 2048,
        'file_path' => 'patients/1/a.pdf',
    ]);

    $service = app(IStorageService::class);
    $cacheKey = "therapist:{$therapist->id}:storage_used_bytes";

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(2048);

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 4096,
        'file_path' => 'patients/1/b.pdf',
    ]);

    Cache::forget($cacheKey);

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(6144);
});

it('caches admin system stats for 60 seconds', function (): void {
    Cache::flush();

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

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 999999]);

    $service = app(IStorageService::class);
    $cacheKey = 'admin:storage:stats';

    expect(Cache::has($cacheKey))->toBeFalse();

    $stats = $service->getSystemStats();

    expect($stats['total_used_bytes'])->toBeGreaterThanOrEqual(1024)
        ->and(Cache::has($cacheKey))->toBeTrue();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 2,
        'file_name' => 'b.pdf',
        'file_size' => 999999,
        'file_path' => 'patients/1/b.pdf',
    ]);

    expect($service->getSystemStats()['total_used_bytes'])->toBe($stats['total_used_bytes']);
});

it('invalidates admin system stats cache when quota is updated', function (): void {
    Cache::flush();

    $therapist = makeTherapistProfile();
    $service = app(IStorageService::class);

    $service->getSystemStats();
    expect(Cache::has('admin:storage:stats'))->toBeTrue();

    $service->updateQuota(new UpdateStorageQuotaData(
        therapistProfileId: (int) $therapist->id,
        quotaMb: 2048,
    ));

    expect(Cache::has('admin:storage:stats'))->toBeFalse();
});
