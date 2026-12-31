<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Domains\Exports\Support\ExpireExportsEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;
use Illuminate\Console\Command;

/**
 * Deletes the R2 objects of one export kind past their expires_at and marks the rows expired.
 */
abstract class ExpireExportsCommand extends Command
{
    abstract protected function strategy(): ExportTenantStrategy;

    /** The export kind in the summary line, e.g. "physio". */
    abstract protected function kind(): string;

    public function handle(ExpireExportsEngine $engine): int
    {
        $result = $engine->execute($this->strategy());

        foreach ($result->messages as $message) {
            $this->line($message);
        }

        $this->info("Expired {$result->processed} {$this->kind()} export(s).");

        if ($result->failed > 0) {
            $this->line("{$result->failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
