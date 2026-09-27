<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Support\UploadGuard;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileStorageUsage extends Command
{
    protected $signature = 'theralink:reconcile-storage';

    protected $description = 'Recalculate storage_used_bytes for all therapists from the file_usage ledger';

    public function __construct(
        private readonly IStorageRepository $repository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $therapists = TherapistProfile::query()->get(['id']);
        $fixed = 0;
        $skipped = 0;

        foreach ($therapists as $therapist) {
            $therapistProfileId = (int) $therapist->id;

            if (UploadGuard::hasReservationPending($therapistProfileId)) {
                $this->line("Therapist {$therapistProfileId}: skipped (pending reservation)");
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

                $this->line("Therapist {$therapistProfileId}: {$recorded} → {$actual} bytes");
                $fixed++;
            }
        }

        if ($skipped > 0) {
            $this->info("Skipped {$skipped} therapist(s) with pending reservation.");
        }

        $this->info("Reconciled {$fixed} therapist(s).");

        if ($fixed > 0) {
            cache()->forget('admin:storage:stats');
        }

        return self::SUCCESS;
    }
}
