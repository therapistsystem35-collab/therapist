<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ExpireExportsCommand;
use App\Domains\Exports\Support\ExportTenantStrategy;

class CleanAdminExports extends ExpireExportsCommand
{
    protected $signature = 'theralink:clean-admin-exports';

    protected $description = 'Delete R2 objects and expire admin export requests past their expires_at';

    protected function strategy(): ExportTenantStrategy
    {
        return ExportTenantStrategy::admin();
    }

    protected function kind(): string
    {
        return 'admin';
    }
}
