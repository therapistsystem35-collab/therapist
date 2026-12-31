<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ExpireExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class CleanPhysioExports extends ExpireExportsCommand
{
    protected $signature = 'theralink:clean-physio-exports';

    protected $description = 'Delete R2 objects and expire physio export requests past their expires_at';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::physio();
    }

    protected function kind(): string
    {
        return 'physio';
    }
}
