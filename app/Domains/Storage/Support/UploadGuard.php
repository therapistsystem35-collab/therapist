<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Exceptions\StorageQuotaExceededException;
use App\Domains\Storage\Exceptions\UploadRateLimitException;
use App\Domains\Storage\Repositories\StorageRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

final class UploadGuard
{
    /**
     * Short-lived marker so ReconcileStorageUsage does not stomp in-flight
     * optimistic reservations before file_usage catches up.
     *
     * 300s: max upload is 20 MB; R2 disk has no HTTP timeout and AWS legacy
     * retries up to 3 times — generous enough for R2 + retry, not forever.
     */
    public const int RESERVATION_PENDING_TTL_SECONDS = 300;

    private const string RESERVATION_PENDING_KEY_PREFIX = 'storage_quota_reservation_pending:';

    /**
     * Rate-limit the therapist and optionally atomically reserve quota bytes
     * against therapist_profiles.storage_used_bytes.
     *
     * @throws StorageQuotaExceededException
     * @throws UploadRateLimitException
     */
    public static function guard(
        int $therapistProfileId,
        int $incomingFileBytes,
        bool $reserveQuota = true,
    ): ?StorageQuotaReservation {
        self::assertWithinRateLimit($therapistProfileId);

        if (! $reserveQuota) {
            return null;
        }

        return self::reserve($therapistProfileId, $incomingFileBytes);
    }

    /**
     * @throws UploadRateLimitException
     */
    public static function assertWithinRateLimit(int $therapistProfileId): void
    {
        self::assertWithinRateLimitKey("upload:therapist:{$therapistProfileId}");
    }

    /**
     * @throws UploadRateLimitException
     */
    public static function assertWithinAdminRateLimit(int $adminUserId): void
    {
        self::assertWithinRateLimitKey("upload:admin:{$adminUserId}");
    }

    /**
     * @throws UploadRateLimitException
     */
    private static function assertWithinRateLimitKey(string $rateLimitKey): void
    {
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
    }

    /**
     * Atomically reserve $incomingFileBytes on the therapist profile counter.
     *
     * @throws StorageQuotaExceededException
     */
    public static function reserve(
        int $therapistProfileId,
        int $incomingFileBytes,
    ): StorageQuotaReservation {
        $repository = app(StorageRepository::class);

        if (! $repository->tryReserveBytes($therapistProfileId, $incomingFileBytes)) {
            $quotaMb = $repository->getQuotaMb($therapistProfileId);

            Log::warning('Storage: quota exceeded, upload blocked', [
                'therapist_id' => $therapistProfileId,
                'quota_mb' => $quotaMb,
                'file_size' => $incomingFileBytes,
            ]);

            self::auditQuotaBlockedUpload($therapistProfileId, $quotaMb, $incomingFileBytes);

            throw new StorageQuotaExceededException(
                'Storage quota exceeded. Please contact your administrator to increase your limit.',
            );
        }

        self::markReservationPending($therapistProfileId);

        return new StorageQuotaReservation(
            therapistProfileId: $therapistProfileId,
            reservedBytes: $incomingFileBytes,
        );
    }

    public static function release(StorageQuotaReservation $reservation): void
    {
        app(StorageRepository::class)->releaseReservedBytes(
            $reservation->therapistProfileId,
            $reservation->reservedBytes,
        );

        self::clearReservationPending($reservation->therapistProfileId);
    }

    /**
     * Clear one pending-reservation ref after file_usage has recorded the bytes.
     */
    public static function clearReservationPending(int $therapistProfileId): void
    {
        $key = self::reservationPendingKey($therapistProfileId);
        $count = (int) Cache::get($key, 0);

        if ($count <= 1) {
            Cache::forget($key);

            return;
        }

        Cache::put(
            $key,
            $count - 1,
            now()->addSeconds(self::RESERVATION_PENDING_TTL_SECONDS),
        );
    }

    public static function hasReservationPending(int $therapistProfileId): bool
    {
        return Cache::has(self::reservationPendingKey($therapistProfileId));
    }

    public static function reservationPendingKey(int $therapistProfileId): string
    {
        return self::RESERVATION_PENDING_KEY_PREFIX.$therapistProfileId;
    }

    private static function markReservationPending(int $therapistProfileId): void
    {
        $key = self::reservationPendingKey($therapistProfileId);
        $count = (int) Cache::get($key, 0);

        Cache::put(
            $key,
            $count + 1,
            now()->addSeconds(self::RESERVATION_PENDING_TTL_SECONDS),
        );
    }

    private static function auditQuotaBlockedUpload(
        int $therapistProfileId,
        int $quotaMb,
        int $incomingFileBytes,
    ): void {
        try {
            app(AuditLogService::class)->log(
                AuditAction::StorageUploadBlockedQuota,
                actorId: auth()->id(),
                newValues: [
                    'quota_mb' => $quotaMb,
                    'file_size' => $incomingFileBytes,
                ],
                entityType: 'therapist_profile',
                entityId: $therapistProfileId,
            );
        } catch (Throwable $exception) {
            try {
                SystemErrorReporter::report('storage.upload_blocked_quota_audit_failed', 'error', [
                    'exception_class' => $exception::class,
                    'message' => $exception->getMessage(),
                    'therapist_id' => $therapistProfileId,
                ], $exception);
            } catch (Throwable) {
                // Logging must never hide the original quota exception.
            }
        }
    }
}
