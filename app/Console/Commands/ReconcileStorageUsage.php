<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileStorageUsage extends Command
{
    protected $signature = 'theralink:reconcile-storage';

    protected $description = 'Recalculate storage_used_bytes for all therapists from actual document rows';

    public function __construct(
        private readonly IStorageRepository $repository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $therapists = TherapistProfile::query()->get(['id']);
        $fixed = 0;

        foreach ($therapists as $therapist) {
            $actual = $this->repository->calculateActualUsedBytes((int) $therapist->id);
            $recorded = $this->repository->getUsedBytes((int) $therapist->id);

            if ($actual !== $recorded) {
                DB::table('therapist_profiles')
                    ->where('id', $therapist->id)
                    ->update(['storage_used_bytes' => $actual]);

                cache()->forget("therapist:{$therapist->id}:storage_used_bytes");

                $this->line("Therapist {$therapist->id}: {$recorded} → {$actual} bytes");
                $fixed++;
            }
        }

        $this->info("Reconciled {$fixed} therapist(s).");

        if ($fixed > 0) {
            cache()->forget('admin:storage:stats');
        }

        return self::SUCCESS;
    }
}
