<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Livewire\Livewire;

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

it('turns maintenance off and audits it', function (): void {
    maintenanceCommandSetting()->forceFill(['maintenance_mode' => true])->save();
    app(IMaintenanceModeRepository::class)->forget();

    $this->artisan('theralink:maintenance', ['state' => 'off'])
        ->expectsOutput('Maintenance mode is now OFF.')
        ->assertSuccessful();

    expect(AdminSetting::query()->find(1)->maintenance_mode)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'settings.updated')->sole()->new_values['maintenance_mode'])
        ->toBe(['old' => true, 'new' => false, 'source' => 'artisan']);
});

it('writes nothing and audits nothing when the state does not change', function (): void {
    maintenanceCommandSetting();

    $this->artisan('theralink:maintenance', ['state' => 'off'])
        ->expectsOutput('Maintenance mode was already OFF. Nothing changed.')
        ->assertSuccessful();

    expect(AuditLog::query()->where('action', 'settings.updated')->exists())->toBeFalse();
});

it('reports the status', function (bool $enabled, string $expected): void {
    maintenanceCommandSetting()->forceFill(['maintenance_mode' => $enabled])->save();
    app(IMaintenanceModeRepository::class)->forget();

    $this->artisan('theralink:maintenance', ['state' => 'status'])
        ->expectsOutput($expected)
        ->assertSuccessful();
})->with([
    'on' => [true, 'Maintenance mode is ON. Only admins can use TheraLink.'],
    'off' => [false, 'Maintenance mode is OFF.'],
]);

it('refuses an unknown state', function (): void {
    $this->artisan('theralink:maintenance', ['state' => 'down'])
        ->expectsOutput('Use one of: on, off, status.')
        ->assertFailed();
});

it('never uses Laravel artisan down', function (): void {
    maintenanceCommandSetting();

    $this->artisan('theralink:maintenance', ['state' => 'on'])->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('audits the Settings page toggle with source settings and the admin as actor', function (): void {
    maintenanceCommandSetting();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(SystemSettings::class)
        ->set('formGeneral.maintenance_mode', true)
        ->call('saveGeneral')
        ->assertHasNoErrors()
        ->assertRedirect(SystemSettings::getUrl());

    $audit = AuditLog::query()->where('action', 'settings.updated')->sole();

    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values)->toBe([
            'maintenance_mode' => ['old' => false, 'new' => true, 'source' => 'settings'],
        ])
        ->and(app(MaintenanceModeService::class)->isOn())->toBeTrue();
});

it('does not reload the Settings page when maintenance mode is unchanged', function (): void {
    maintenanceCommandSetting();

    Livewire::actingAs(User::factory()->admin()->create())
        ->test(SystemSettings::class)
        ->set('formGeneral.waiting_list_enabled', false)
        ->call('saveGeneral')
        ->assertNoRedirect();

    expect(AuditLog::query()->where('action', 'settings.updated')->sole()->new_values)
        ->not->toHaveKey('maintenance_mode');
});
