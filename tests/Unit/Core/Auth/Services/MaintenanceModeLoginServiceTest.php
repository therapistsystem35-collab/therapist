<?php

declare(strict_types=1);

use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;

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
}

beforeEach(function () {
    config()->set('maintenance.super_admin_emails', ['admin@example.com']);
});

it('allows login for any email when maintenance mode is off', function () {
    seedMaintenanceMode(false);

    $service = app(MaintenanceModeLoginService::class);

    expect($service->canLogin('therapist@example.com'))->toBeTrue();
    expect($service->canLogin('admin@example.com'))->toBeTrue();
});

it('blocks login when maintenance mode is on unless email is a super admin bypass', function () {
    seedMaintenanceMode(true);

    $service = app(MaintenanceModeLoginService::class);

    expect($service->canLogin('therapist@example.com'))->toBeFalse();
    expect($service->canLogin('admin@example.com'))->toBeTrue();
    expect($service->canLogin('Admin@Example.com'))->toBeTrue();
});

it('treats super admin emails as bypass regardless of maintenance mode', function () {
    seedMaintenanceMode(true);
    $service = app(MaintenanceModeLoginService::class);

    expect($service->isSuperAdminEmail('admin@example.com'))->toBeTrue();
    expect($service->canLogin('admin@example.com'))->toBeTrue();
});
