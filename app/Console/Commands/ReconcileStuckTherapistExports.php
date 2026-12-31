<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ReconcileStuckExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class ReconcileStuckTherapistExports extends ReconcileStuckExportsCommand
{
    protected $signature = 'theralink:reconcile-stuck-therapist-exports';

    protected $description = 'Fail therapist export requests stuck in pending/generating past the job timeout (e.g. a queue-worker timeout kill).';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::therapist();
    }

    protected function kind(): string
    {
        return 'therapist';
    }
}
