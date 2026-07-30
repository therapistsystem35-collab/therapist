<?php

declare(strict_types=1);

use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

it('rejects upload when atomic reserve would exceed quota', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => 1,
        'storage_used_bytes' => 900 * 1024,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    expect(fn () => UploadGuard::guard(
        therapistProfileId: (int) $profile->id,
        incomingFileBytes: 200 * 1024,
    ))->toThrow(StorageQuotaExceededException::class);

    expect((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(900 * 1024);

    $auditLog = AuditLog::query()
        ->where('action', 'storage.upload_blocked_quota')
        ->where('entity_type', 'therapist_profile')
        ->where('entity_id', $profile->id)
        ->first();

    expect($auditLog)->not->toBeNull()
        ->and($auditLog->new_values)->toMatchArray([
            'quota_mb' => 1,
            'file_size' => 200 * 1024,
        ]);
});

it('reserves bytes when used plus incoming equals quota', function (): void {
    $profile = makeTherapistProfile();
    $quotaBytes = 10 * 1024 * 1024;
    $profile->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 9 * 1024 * 1024,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    $reservation = UploadGuard::guard(
        therapistProfileId: (int) $profile->id,
        incomingFileBytes: 1 * 1024 * 1024,
    );

    expect($reservation)->not->toBeNull()
        ->and($reservation->reservedBytes)->toBe(1 * 1024 * 1024)
        ->and((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe($quotaBytes);

    UploadGuard::release($reservation);
});

it('skips quota ceiling when max_storage is unlimited but still increments', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => -1,
        'storage_used_bytes' => 900 * 1024 * 1024,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    $incoming = 500 * 1024 * 1024;
    $reservation = UploadGuard::guard(
        therapistProfileId: (int) $profile->id,
        incomingFileBytes: $incoming,
    );

    expect((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(900 * 1024 * 1024 + $incoming);

    UploadGuard::release($reservation);
});

it('rate-limits without reserving when reserveQuota is false', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => 1,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    $reservation = UploadGuard::guard(
        therapistProfileId: (int) $profile->id,
        incomingFileBytes: 1024,
        reserveQuota: false,
    );

    expect($reservation)->toBeNull()
        ->and((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(0);
});

it('releases a reservation back to storage_used_bytes', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    $reservation = UploadGuard::reserve((int) $profile->id, 2500);
    expect((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(2500)
        ->and(UploadGuard::hasReservationPending((int) $profile->id))->toBeTrue()
        ->and(Cache::get(UploadGuard::reservationPendingKey((int) $profile->id)))->toBe(1);

    UploadGuard::release($reservation);

    expect((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(0)
        ->and(UploadGuard::hasReservationPending((int) $profile->id))->toBeFalse();
});

it('refcounts pending markers across overlapping reservations', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => 10,
        'storage_used_bytes' => 0,
    ])->saveQuietly();

    RateLimiter::clear('upload:therapist:'.$profile->id);

    $first = UploadGuard::reserve((int) $profile->id, 100);
    $second = UploadGuard::reserve((int) $profile->id, 200);

    expect(Cache::get(UploadGuard::reservationPendingKey((int) $profile->id)))->toBe(2);

    UploadGuard::clearReservationPending((int) $profile->id);
    expect(UploadGuard::hasReservationPending((int) $profile->id))->toBeTrue()
        ->and(Cache::get(UploadGuard::reservationPendingKey((int) $profile->id)))->toBe(1);

    UploadGuard::release($second);
    expect(UploadGuard::hasReservationPending((int) $profile->id))->toBeFalse();

    UploadGuard::release($first);
});

it('exposes tryReserveBytes on the storage repository', function (): void {
    $profile = makeTherapistProfile();
    $profile->forceFill([
        'max_storage' => 1,
        'storage_used_bytes' => 512 * 1024,
    ])->saveQuietly();

    $repo = app(IStorageRepository::class);

    expect($repo->tryReserveBytes((int) $profile->id, 512 * 1024))->toBeTrue()
        ->and($repo->tryReserveBytes((int) $profile->id, 1))->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $profile->id)->value('storage_used_bytes'))
        ->toBe(1024 * 1024);
});
