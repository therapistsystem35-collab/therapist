<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Support\ExpireExportsEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;

final class ExpireTherapistExportsAction
{
    public function __construct(
        private readonly ExpireExportsEngine $expireExportsEngine,
    ) {}

    public function execute(): ExportCleanupResult
    {
        return $this->expireExportsEngine->execute(ExportTenantStrategy::therapist());
    }
}
