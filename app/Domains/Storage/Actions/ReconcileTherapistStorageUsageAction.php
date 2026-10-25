<?php

declare(strict_types=1);

namespace App\Domains\Storage\Actions;

use App\Domains\Storage\DTO\StorageReconcileResult;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Storage\Support\UploadGuard;

final class ReconcileTherapistStorageUsageAction
{
    public function __construct(
        private readonly StorageRepository $repository,
    ) {}

    public function execute(): StorageReconcileResult
    {
        $rows = $this->repository->listActualVsRecordedBytes();
        $fixed = 0;
        $skipped = 0;
        $messages = [];
        $updates = [];

        foreach ($rows as $row) {
            $therapistProfileId = (int) $row->id;

            if (UploadGuard::hasReservationPending($therapistProfileId)) {
                $messages[] = "Therapist {$therapistProfileId}: skipped (pending reservation)";
                $skipped++;

                continue;
            }

            $actual = (int) $row->actual_bytes;
            $recorded = (int) $row->recorded_bytes;

            if ($actual === $recorded) {
                continue;
            }

            $updates[$therapistProfileId] = $actual;
            $messages[] = "Therapist {$therapistProfileId}: {$recorded} → {$actual} bytes";
            $fixed++;
        }

        if ($updates !== []) {
            $this->repository->batchUpdateUsedBytes($updates);

            foreach (array_keys($updates) as $therapistProfileId) {
                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
            }

            cache()->forget('admin:storage:stats');
        }

        return new StorageReconcileResult(fixed: $fixed, skipped: $skipped, messages: $messages);
    }
}
