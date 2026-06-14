<?php

declare(strict_types=1);

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('creates the singleton settings row on first mount with seeded defaults', function () {
    expect(AdminSetting::query()->count())->toBe(0);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->assertSuccessful()
        ->assertSet('formGeneral.maintenance_mode', false)
        ->assertSet('formNotifications.payment_reminder', true)
        ->assertSet('formNotifications.expiry_reminders', true);

    expect(AdminSetting::query()->count())->toBe(1);
});

it('persists General Settings on saveGeneral and remains a singleton', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formGeneral.maintenance_mode', true)
        ->call('saveGeneral')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row)->not->toBeNull();
    expect($row->maintenance_mode)->toBeTrue();
    expect(AdminSetting::query()->count())->toBe(1);
});

it('persists Notifications save', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formNotifications.payment_reminder', false)
        ->set('formNotifications.expiry_reminders', true)
        ->call('saveNotifications')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row->payment_reminder)->toBeFalse();
    expect($row->expiry_reminders)->toBeTrue();
});

it('forbids non-admin users from accessing the settings page', function () {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(SystemSettings::class)
        ->assertForbidden();
});

it('binds the IAdminSettingService and IAdminSettingRepository interfaces', function () {
    expect(app(\App\Domains\Settings\Interface\Repositories\IAdminSettingRepository::class))
        ->toBeInstanceOf(\App\Domains\Settings\Repositories\AdminSettingRepository::class);

    expect(app(\App\Domains\Settings\Interface\Services\IAdminSettingService::class))
        ->toBeInstanceOf(\App\Domains\Settings\Services\AdminSettingService::class);
});

it('rejects mismatched password confirmation on save', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formPassword.password', 'new-secure-password')
        ->set('formPassword.confirm_password', 'different-password')
        ->call('savePassword')
        ->assertHasErrors(['formPassword.confirm_password']);
});

it('changes the logged-in admin password and clears the form', function () {
    $admin = User::factory()->admin()->create([
        'password' => Hash::make('old-password'),
    ]);
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formPassword.password', 'new-secure-password')
        ->set('formPassword.confirm_password', 'new-secure-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertSet('formPassword.password', '')
        ->assertSet('formPassword.confirm_password', '');

    $admin->refresh();

    expect(Hash::check('new-secure-password', $admin->password))->toBeTrue();
});

it('rate limits admin password change attempts to two per hour', function () {
    $admin = User::factory()->admin()->create([
        'password' => Hash::make('old-password'),
    ]);
    $this->actingAs($admin);

    $component = Livewire::test(SystemSettings::class);

    $component
        ->set('formPassword.password', 'first-new-password')
        ->set('formPassword.confirm_password', 'first-new-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertNotified();

    $component
        ->set('formPassword.password', 'second-new-password')
        ->set('formPassword.confirm_password', 'second-new-password')
        ->call('savePassword')
        ->assertHasNoErrors()
        ->assertNotified();

    $component
        ->set('formPassword.password', 'third-new-password')
        ->set('formPassword.confirm_password', 'third-new-password')
        ->call('savePassword')
        ->assertNotified();

    $admin->refresh();

    expect(Hash::check('second-new-password', $admin->password))->toBeTrue();
    expect(Hash::check('third-new-password', $admin->password))->toBeFalse();
});
