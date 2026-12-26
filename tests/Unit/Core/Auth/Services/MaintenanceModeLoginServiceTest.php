<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Users\Models\User;

function seedMaintenanceMode(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1);

    if ($setting === null) {
        $setting = new AdminSetting;
        $setting->id = 1;
        $setting->fill(AdminSettingDefaults::defaults());
    }

    $setting->maintenance_mode = $enabled;
    $setting->save();

    app(IMaintenanceModeRepository::class)->forget();
}

it('allows every user when maintenance mode is off', function () {
    seedMaintenanceMode(false);

    $service = app(MaintenanceModeService::class);
    $therapist = User::factory()->therapist()->create();
    $admin = User::factory()->admin()->create();

    expect($service->allowsUser($therapist))->toBeTrue()
        ->and($service->allowsUser($admin))->toBeTrue()
        ->and($service->isOn())->toBeFalse();
});

it('allows only active admins when maintenance mode is on', function () {
    seedMaintenanceMode(true);

    $service = app(MaintenanceModeService::class);
    $therapist = User::factory()->therapist()->create();
    $admin = User::factory()->admin()->create(['is_active' => true]);
    $inactiveAdmin = User::factory()->admin()->create(['is_active' => false]);

    expect($service->isOn())->toBeTrue()
        ->and($service->allowsUser($therapist))->toBeFalse()
        ->and($service->allowsUser($admin))->toBeTrue()
        ->and($service->allowsUser($inactiveAdmin))->toBeFalse()
        ->and($service->allowsUser(null))->toBeFalse();
});
