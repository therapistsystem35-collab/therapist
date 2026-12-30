<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Services\StorageService;
use Throwable;

/**
 * Shared upload choreography: quota reserve → R2 put (or duplicate reuse) → persist → notify.
 * Domain Actions supply ownership checks, duplicate lookup, path builder, and persist callback.
 */
final class DocumentUploadPipeline
{
    public function __construct(
        private readonly StorageService $storageService,
    ) {}

    /**
     * @param  callable(string $storagePath, HashedUploadBytes $bytes): mixed  $persist
     */
    public function run(DocumentUploadPlan $plan, HashedUploadBytes $bytes, callable $persist): mixed
    {
        $isDuplicate = $plan->existingPath !== null && $plan->existingPath !== '';
        $reservation = null;
        $storedNewObject = false;
        $storagePath = '';
        $completed = false;
        $result = null;

        try {
            if ($plan->uploaderIsAdmin) {
                if (! $plan->bypassRateLimit) {
                    UploadGuard::assertWithinAdminRateLimit($plan->uploadedBy);
                }
            } else {
                $therapistProfileId = (int) $plan->therapistProfileId;
                $reservation = UploadGuard::guard(
                    $therapistProfileId,
                    $bytes->size,
                    reserveQuota: ! $isDuplicate,
                );
            }

            if ($isDuplicate) {
                $storagePath = (string) $plan->existingPath;
            } else {
                $buildPath = $plan->buildPath;
                $storagePath = $buildPath($bytes->extension);
                PatientDocumentStorage::disk()->put($storagePath, $bytes->contents, 'private');
                $storedNewObject = true;
            }

            $result = $persist($storagePath, $bytes);

            // The record is committed and points at the object: from here on nothing may release the quota or
            // delete the object, or the saved document would point at a file that is gone.
            $completed = true;
        } finally {
            if (! $completed) {
                $this->undo($reservation, $storedNewObject ? $storagePath : '');
            }
        }

        $this->afterPersist($plan, $reservation, $isDuplicate);

        return $result;
    }

    /**
     * Cache upkeep and the quota notices after a committed upload. Best effort: a cache or notification
     * outage is reported and the upload still succeeds (the counters expire, the notice is only a notice).
     */
    private function afterPersist(DocumentUploadPlan $plan, ?StorageQuotaReservation $reservation, bool $isDuplicate): void
    {
        try {
            if ($reservation instanceof StorageQuotaReservation) {
                UploadGuard::clearReservationPending((int) $plan->therapistProfileId);
            }

            if (! $plan->uploaderIsAdmin && ! $isDuplicate && $plan->therapistProfileId !== null) {
                $therapistProfileId = (int) $plan->therapistProfileId;
                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
                cache()->forget('admin:storage:stats');

                if ($plan->previousStatus !== null && $plan->previousPercent !== null) {
                    $this->storageService->notifyAfterUpload(
                        $therapistProfileId,
                        $plan->previousStatus,
                        $plan->previousPercent,
                    );
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * The upload did not persist: give the reserved quota back and remove the object it stored. A cleanup
     * failure is reported, never thrown, so the caller sees the error that stopped the upload.
     */
    private function undo(?StorageQuotaReservation $reservation, string $storedPath): void
    {
        try {
            if ($reservation instanceof StorageQuotaReservation) {
                UploadGuard::release($reservation);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            if ($storedPath !== '') {
                PatientDocumentStorage::disk()->delete($storedPath);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
