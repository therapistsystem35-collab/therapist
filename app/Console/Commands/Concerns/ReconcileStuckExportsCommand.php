<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Domains\Exports\Support\ExportTenantStrategy;
use App\Domains\Exports\Support\ReconcileStuckExportsEngine;
use Illuminate\Console\Command;

/**
 * Fails the requests of one export kind left in pending/generating past the job timeout.
 */
abstract class ReconcileStuckExportsCommand extends Command
{
    abstract protected function strategy(): ExportTenantStrategy;

    /** The export kind in the summary line, e.g. "physio". */
    abstract protected function kind(): string;

    public function handle(ReconcileStuckExportsEngine $engine): int
    {
        $result = $engine->execute($this->strategy());

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Reconciled {$result->processed} stuck {$this->kind()} export(s).");

        return self::SUCCESS;
    }
}
