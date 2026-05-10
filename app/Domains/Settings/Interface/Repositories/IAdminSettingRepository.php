<?php

declare(strict_types=1);

namespace App\Domains\Settings\Interface\Repositories;

use App\Domains\Settings\Models\AdminSetting;

interface IAdminSettingRepository
{
    /**
     * Returns the singleton admin settings row, creating it with the provided
     * defaults if it does not yet exist.
     *
     * @param  array<string, mixed>  $defaults
     */
    public function getOrCreateDefaults(array $defaults): AdminSetting;

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(AdminSetting $setting, array $values): AdminSetting;
}
