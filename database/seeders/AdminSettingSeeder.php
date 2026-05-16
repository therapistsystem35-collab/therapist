<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;
use Illuminate\Database\Seeder;

class AdminSettingSeeder extends Seeder
{
    /**
     * Seed the singleton admin settings row.
     *
     * Defaults live in {@see AdminSettingDefaults} so the seeder, the
     * service, and any future code share a single source of truth.
     *
     * Idempotent: re-running `db:seed` will not overwrite admin
     * customizations once the row exists.
     */
    public function run(): void
    {
        if (AdminSetting::query()->find(1) !== null) {
            return;
        }

        $setting = new AdminSetting;
        $setting->id = 1;
        $setting->fill(AdminSettingDefaults::defaults());
        $setting->save();
    }
}
