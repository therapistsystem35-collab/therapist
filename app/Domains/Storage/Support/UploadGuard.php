<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Therapists\Support\TherapistUsageFormatter;
use Illuminate\Support\Facades\Log;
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
        int $quotaMb = 0,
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

        if (TherapistUsageFormatter::isUnlimited($quotaMb)) {
            return;
        }

        if (($currentUsedBytes + $incomingFileBytes) > $quotaBytes) {
            $quotaMb = (int) round($quotaBytes / (1024 * 1024));

            Log::warning('Storage: quota exceeded, upload blocked', [
                'therapist_id' => $therapistProfileId,
                'quota_mb' => $quotaMb,
                'used_bytes' => $currentUsedBytes,
                'file_size' => $incomingFileBytes,
            ]);

            throw new StorageQuotaExceededException(
                'Storage quota exceeded. Please contact your administrator to increase your limit.',
            );
        }
    }
}
