<?php

declare(strict_types=1);

namespace App\Domains\Settings\Repositories;

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;

final class MaintenanceModeRepository implements IMaintenanceModeRepository
{
    private ?bool $enabled = null;

    public function isEnabled(): bool
    {
        // No row yet means the defaults, where maintenance is off. Reading never creates the row.
        return $this->enabled ??= (bool) AdminSetting::query()->whereKey(1)->value('maintenance_mode');
    }

    public function forget(): void
    {
        $this->enabled = null;
    }
}
