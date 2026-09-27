<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ReconcileStuckTherapistExportsAction;
use Illuminate\Console\Command;

class ReconcileStuckTherapistExports extends Command
{
    protected $signature = 'theralink:reconcile-stuck-therapist-exports';

    protected $description = 'Fail therapist export requests stuck in pending/generating past the job timeout (e.g. a queue-worker timeout kill).';

    public function handle(ReconcileStuckTherapistExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Reconciled {$result->processed} stuck therapist export(s).");

        return self::SUCCESS;
    }
}
