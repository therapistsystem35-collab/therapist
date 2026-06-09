<?php

declare(strict_types=1);

use App\Domains\Storage\Interface\Services\IStorageService;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('caches storage_used_bytes for 60 seconds', function (): void {
    Cache::flush();

    $therapist = makeTherapistProfile();

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 4096]);

    $service = app(IStorageService::class);
    $cacheKey = "therapist:{$therapist->id}:storage_used_bytes";

    expect(Cache::has($cacheKey))->toBeFalse();

    $stats = $service->getStats((int) $therapist->id);

    expect($stats['used_bytes'])->toBe(4096)
        ->and(Cache::has($cacheKey))->toBeTrue();

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 8192]);

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(4096);
});

it('returns fresh value after cache is invalidated', function (): void {
    Cache::flush();

    $therapist = makeTherapistProfile();

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 2048]);

    $service = app(IStorageService::class);
    $cacheKey = "therapist:{$therapist->id}:storage_used_bytes";

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(2048);

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 6144]);

    Cache::forget($cacheKey);

    expect($service->getStats((int) $therapist->id)['used_bytes'])->toBe(6144);
});
