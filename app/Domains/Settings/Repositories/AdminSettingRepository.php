<?php

declare(strict_types=1);

namespace App\Domains\Settings\Repositories;

use App\Domains\Settings\Interface\Repositories\IAdminSettingRepository;
use App\Domains\Settings\Models\AdminSetting;

class AdminSettingRepository implements IAdminSettingRepository
{
    public function getOrCreateDefaults(array $defaults): AdminSetting
    {
        return AdminSetting::query()->firstOrCreate(['id' => 1], $defaults);
    }

    public function update(AdminSetting $setting, array $values): AdminSetting
    {
        $setting->update($values);

        return $setting->fresh() ?? $setting;
    }
}
