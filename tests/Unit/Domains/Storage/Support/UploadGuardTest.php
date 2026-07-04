<?php

declare(strict_types=1);

use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Support\UploadGuard;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    RateLimiter::clear('upload:therapist:42');
});

it('rejects upload when used bytes plus incoming exceed quota', function (): void {
    $quotaMb = 10;
    $quotaBytes = $quotaMb * 1024 * 1024;

    expect(fn () => UploadGuard::check(
        therapistProfileId: 42,
        incomingFileBytes: 2 * 1024 * 1024,
        currentUsedBytes: 9 * 1024 * 1024,
        quotaBytes: $quotaBytes,
        quotaMb: $quotaMb,
    ))->toThrow(StorageQuotaExceededException::class);
});

it('allows upload when used bytes plus incoming equal quota', function (): void {
    $quotaMb = 10;
    $quotaBytes = $quotaMb * 1024 * 1024;

    UploadGuard::check(
        therapistProfileId: 42,
        incomingFileBytes: 1 * 1024 * 1024,
        currentUsedBytes: 9 * 1024 * 1024,
        quotaBytes: $quotaBytes,
        quotaMb: $quotaMb,
    );

    expect(true)->toBeTrue();
});

it('skips byte quota check when quota mb is -1', function (): void {
    UploadGuard::check(
        therapistProfileId: 42,
        incomingFileBytes: 500 * 1024 * 1024,
        currentUsedBytes: 900 * 1024 * 1024,
        quotaBytes: -1,
        quotaMb: -1,
    );

    expect(true)->toBeTrue();
});
