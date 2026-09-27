<?php

declare(strict_types=1);

namespace App\Domains\Storage\Support;

use App\Domains\Storage\DTO\DocumentUploadPlan;
use App\Domains\Storage\DTO\HashedUploadBytes;
use App\Domains\Storage\DTO\StorageQuotaReservation;
use App\Domains\Storage\Services\StorageService;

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

            $completed = true;

            return $result;
        } finally {
            if (! $completed) {
                if ($reservation instanceof StorageQuotaReservation) {
                    UploadGuard::release($reservation);
                }

                if ($storedNewObject && $storagePath !== '') {
                    PatientDocumentStorage::disk()->delete($storagePath);
                }
            }
        }
    }
}
