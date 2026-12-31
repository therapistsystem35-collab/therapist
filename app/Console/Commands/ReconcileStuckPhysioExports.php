<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReconcileStuckExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class ReconcileStuckPhysioExports extends ReconcileStuckExportsCommand
{
    protected $signature = 'theralink:reconcile-stuck-physio-exports';

    protected $description = 'Fail physio export requests stuck in pending/generating past the job timeout.';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::physio();
    }

    protected function kind(): string
    {
        return 'physio';
    }
}
