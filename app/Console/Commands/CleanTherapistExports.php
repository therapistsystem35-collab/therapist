<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ExpireExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class CleanTherapistExports extends ExpireExportsCommand
{
    protected $signature = 'theralink:clean-therapist-exports';

    protected $description = 'Delete R2 objects and expire therapist export requests past their expires_at';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::therapist();
    }

    protected function kind(): string
    {
        return 'therapist';
    }
}
