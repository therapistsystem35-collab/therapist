<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Audit\Actions\ClearSystemErrorsAction;
use Illuminate\Console\Command;

final class PruneSystemErrorsCommand extends Command
{
    protected $signature = 'theralink:prune-system-errors
                            {--days= : Delete rows older than this many days (default: SYSTEM_ERRORS_RETENTION_DAYS or 30)}';

    protected $description = 'Delete system_errors rows older than the retention window';

    public function handle(ClearSystemErrorsAction $action): int
    {
        $days = (int) ($this->option('days') ?: env('SYSTEM_ERRORS_RETENTION_DAYS', 30));
        $days = max(1, $days);
        $cutoff = now()->subDays($days);

        $deleted = $action->execute(olderThan: $cutoff);

        $this->info("Deleted {$deleted} system error(s) older than {$days} day(s) (before {$cutoff->toDateTimeString()}).");

        return self::SUCCESS;
    }
}
