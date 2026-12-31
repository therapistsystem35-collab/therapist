<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReconcileStuckExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class ReconcileStuckAdminExports extends ReconcileStuckExportsCommand
{
    protected $signature = 'theralink:reconcile-stuck-admin-exports';

    protected $description = 'Fail admin export requests stuck in pending/generating past the job timeout';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::admin();
    }

    protected function kind(): string
    {
        return 'admin';
    }
}
