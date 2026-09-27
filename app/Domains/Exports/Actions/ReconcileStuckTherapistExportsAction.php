<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Support\ExportTenantStrategy;
use App\Domains\Exports\Support\ReconcileStuckExportsEngine;

final class ReconcileStuckTherapistExportsAction
{
    public function __construct(
        private readonly ReconcileStuckExportsEngine $reconcileStuckExportsEngine,
    ) {}

    public function execute(): ExportCleanupResult
    {
        return $this->reconcileStuckExportsEngine->execute(ExportTenantStrategy::therapist());
    }
}
