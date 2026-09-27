<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ReconcileStuckPhysioExportsAction;
use Illuminate\Console\Command;

class ReconcileStuckPhysioExports extends Command
{
    protected $signature = 'theralink:reconcile-stuck-physio-exports';

    protected $description = 'Fail physio export requests stuck in pending/generating past the job timeout.';

    public function handle(ReconcileStuckPhysioExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Reconciled {$result->processed} stuck physio export(s).");

        return self::SUCCESS;
    }
}
