<?php

declare(strict_types=1);

namespace App\Domains\Settings\Repositories;

use App\Domains\Settings\Interface\Repositories\IAdminSettingRepository;
use App\Domains\Settings\Models\AdminSetting;

class AdminSettingRepository implements IAdminSettingRepository
{
    public function getOrCreateDefaults(array $defaults): AdminSetting
    {
        $setting = AdminSetting::query()->find(1);

        if ($setting !== null) {
            return $setting;
        }

        $setting = new AdminSetting;
        $setting->id = 1;
        $setting->fill($defaults);
        $setting->save();

        return $setting;
    }

    public function update(AdminSetting $setting, array $values): AdminSetting
    {
        $setting->update($values);

        return $setting->fresh() ?? $setting;
    }
}
