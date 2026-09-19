<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Actions\ReconcileStuckAdminExportsAction;
use Illuminate\Console\Command;

class ReconcileStuckAdminExports extends Command
{
    protected $signature = 'theralink:reconcile-stuck-admin-exports';

    protected $description = 'Fail admin export requests stuck in pending/generating past the job timeout';

    public function handle(ReconcileStuckAdminExportsAction $action): int
    {
        $result = $action->execute();

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Reconciled {$result->processed} stuck admin export(s).");

        return self::SUCCESS;
    }
}
