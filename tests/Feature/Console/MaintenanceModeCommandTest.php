<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;

function maintenanceCommandSetting(): AdminSetting
{
    return AdminSetting::query()->find(1) ?? tap(new AdminSetting, function (AdminSetting $row): void {
        $row->id = 1;
        $row->fill(AdminSettingDefaults::defaults());
        $row->save();
    });
}

it('turns maintenance on and audits it with source artisan and no actor', function (): void {
    maintenanceCommandSetting();

    $this->artisan('theralink:maintenance', ['state' => 'on'])
        ->expectsOutput('Maintenance mode is now ON.')
        ->assertSuccessful();

    expect(AdminSetting::query()->find(1)->maintenance_mode)->toBeTrue()
        ->and(app(MaintenanceModeService::class)->isOn())->toBeTrue();

    $audit = AuditLog::query()->where('action', 'settings.updated')->sole();

    expect($audit->user_id)->toBeNull()
        ->and($audit->new_values)->toBe([
            'maintenance_mode' => ['old' => false, 'new' => true, 'source' => 'artisan'],
        ]);
});

it('turns maintenance off and reports when already in that state', function (): void {
    $setting = maintenanceCommandSetting();
    $setting->maintenance_mode = true;
    $setting->save();
    app(IMaintenanceModeRepository::class)->forget();

    $this->artisan('theralink:maintenance', ['state' => 'off'])
        ->expectsOutput('Maintenance mode is now OFF.')
        ->assertSuccessful();

    expect(AdminSetting::query()->find(1)->maintenance_mode)->toBeFalse();

    $this->artisan('theralink:maintenance', ['state' => 'off'])
        ->expectsOutput('Maintenance mode was already OFF. Nothing changed.')
        ->assertSuccessful();
});

it('prints status without writing', function (): void {
    maintenanceCommandSetting();

    $this->artisan('theralink:maintenance', ['state' => 'status'])
        ->expectsOutput('Maintenance mode is OFF.')
        ->assertSuccessful();

    expect(AuditLog::query()->where('action', 'settings.updated')->count())->toBe(0);
});

it('rejects an unknown state', function (): void {
    $this->artisan('theralink:maintenance', ['state' => 'maybe'])
        ->expectsOutput('Use one of: on, off, status.')
        ->assertFailed();
});
