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
        $skipped = 0;
        $messages = [];
        $changes = [];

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

            $changes[$therapistProfileId] = ['expected' => $recorded, 'actual' => $actual];
        }

        $written = array_flip($this->repository->compareAndSetUsedBytes($changes));
        $fixed = 0;

        foreach ($changes as $therapistProfileId => $change) {
            if (! isset($written[$therapistProfileId])) {
                // The counter moved after it was read (an upload or delete in flight): leave it to the next run.
                $messages[] = "Therapist {$therapistProfileId}: skipped (usage changed during reconcile)";
                $skipped++;

                continue;
            }

            $messages[] = "Therapist {$therapistProfileId}: {$change['expected']} → {$change['actual']} bytes";
            $fixed++;
            cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
        }

        if ($fixed > 0) {
            cache()->forget('admin:storage:stats');
        }

        return new StorageReconcileResult(fixed: $fixed, skipped: $skipped, messages: $messages);
    }
}
