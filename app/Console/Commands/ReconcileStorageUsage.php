<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Storage\Actions\ReconcileTherapistStorageUsageAction;
use Illuminate\Console\Command;

class ReconcileStorageUsage extends Command
{
    protected $signature = 'theralink:reconcile-storage';

    protected $description = 'Recalculate storage_used_bytes for all therapists from the file_usage ledger';

    public function handle(ReconcileTherapistStorageUsageAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        if ($result->skipped > 0) {
            $this->info("Skipped {$result->skipped} therapist(s) whose usage was changing.");
        }

        $this->info("Reconciled {$result->fixed} therapist(s).");

        return self::SUCCESS;
    }
}
