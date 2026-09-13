<?php

declare(strict_types=1);

namespace App\Domains\Storage\Actions;

use App\Domains\Storage\DTO\StorageReconcileResult;
use App\Domains\Storage\Repositories\StorageRepository;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

final class ReconcileTherapistStorageUsageAction
{
    public function __construct(
        private readonly StorageRepository $repository,
    ) {}

    public function execute(): StorageReconcileResult
    {
        $therapists = TherapistProfile::query()->get(['id']);
        $fixed = 0;
        $skipped = 0;
        $messages = [];

        foreach ($therapists as $therapist) {
            $therapistProfileId = (int) $therapist->id;

            if (UploadGuard::hasReservationPending($therapistProfileId)) {
                $messages[] = "Therapist {$therapistProfileId}: skipped (pending reservation)";
                $skipped++;

                continue;
            }

            $actual = $this->repository->calculateActualUsedBytes($therapistProfileId);
            $recorded = $this->repository->getRecordedUsedBytes($therapistProfileId);

            if ($actual !== $recorded) {
                DB::table('therapist_profiles')
                    ->where('id', $therapistProfileId)
                    ->update(['storage_used_bytes' => $actual]);

                cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");

                $messages[] = "Therapist {$therapistProfileId}: {$recorded} → {$actual} bytes";
                $fixed++;
            }
        }

        if ($fixed > 0) {
            cache()->forget('admin:storage:stats');
        }

        return new StorageReconcileResult(fixed: $fixed, skipped: $skipped, messages: $messages);
    }
}
