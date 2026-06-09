<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use Illuminate\Support\Facades\RateLimiter;

final class UploadGuard
{
    /**
     * @throws StorageQuotaExceededException
     * @throws UploadRateLimitException
     */
    public static function check(
        int $therapistProfileId,
        int $incomingFileBytes,
        int $currentUsedBytes,
        int $quotaBytes,
    ): void {
        $rateLimitKey = "upload:therapist:{$therapistProfileId}";
        $allowed = RateLimiter::attempt(
            $rateLimitKey,
            $maxAttempts = 20,
            fn (): bool => true,
            $decaySeconds = 60,
        );

        if (! $allowed) {
            throw new UploadRateLimitException(
                'Too many uploads. Please wait a moment before uploading again.',
            );
        }

        if (($currentUsedBytes + $incomingFileBytes) > $quotaBytes) {
            throw new StorageQuotaExceededException(
                'Storage quota exceeded. Please contact your administrator to increase your limit.',
            );
        }
    }
}
