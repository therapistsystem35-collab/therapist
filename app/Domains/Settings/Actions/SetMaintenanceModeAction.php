<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\Services\AdminSettingService;

final class SetMaintenanceModeAction
{
    public function __construct(
        private readonly AdminSettingService $adminSettingService,
    ) {}

    /** Returns false when maintenance mode was already in the requested state (nothing written). */
    public function execute(bool $enabled, string $source): bool
    {
        return $this->adminSettingService->setMaintenanceMode($enabled, $source);
    }
}
