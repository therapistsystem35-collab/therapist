<?php

declare(strict_types=1);

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SystemSettings;
use Livewire\Livewire;

it('creates the singleton settings row on first mount with seeded defaults', function () {
    expect(AdminSetting::query()->count())->toBe(0);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->assertSuccessful()
        ->assertSet('formGeneral.system_name', 'Therapist Management System')
        ->assertSet('formGeneral.time_zone', 'UTC')
        ->assertSet('formGeneral.session_timeout', 30)
        ->assertSet('formGeneral.maintenance_mode', false)
        ->assertSet('formBranding.primary_color', '#3e6ab3')
        ->assertSet('formBranding.email_signature', '— Therapist Management Team')
        ->assertSet('formUpload.max_upload_size', 20)
        ->assertSet('formUpload.allowed_file_types', ['pdf', 'jpg', 'png', 'docx'])
        ->assertSet('formNotifications.payment_reminder', true)
        ->assertSet('formNotifications.expiry_reminders', true);

    expect(AdminSetting::query()->count())->toBe(1);
});

it('persists General Settings on saveGeneral and remains a singleton', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formGeneral.system_name', 'My Clinic')
        ->set('formGeneral.time_zone', 'Asia/Riyadh')
        ->set('formGeneral.session_timeout', 60)
        ->set('formGeneral.maintenance_mode', true)
        ->call('saveGeneral')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row)->not->toBeNull();
    expect($row->system_name)->toBe('My Clinic');
    expect($row->time_zone)->toBe('Asia/Riyadh');
    expect($row->session_timeout)->toBe(60);
    expect($row->maintenance_mode)->toBeTrue();
    expect(AdminSetting::query()->count())->toBe(1);
});

it('persists Branding (and keeps brand_logo_url null while uploads are not implemented)', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formBranding.primary_color', '#ff8800')
        ->set('formBranding.email_signature', '— Best regards')
        ->call('saveBranding')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row->primary_color)->toBe('#ff8800');
    expect($row->email_signature)->toBe('— Best regards');
    expect($row->brand_logo_url)->toBeNull();
});

it('rejects an invalid hex color on Branding', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formBranding.primary_color', 'not-a-color')
        ->call('saveBranding')
        ->assertHasErrors(['formBranding.primary_color']);
});

it('persists Upload settings and deduplicates allowed_file_types from toggles', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formUpload.max_upload_size', 50)
        ->set('formUpload.allowed_file_types', ['pdf', 'jpeg', 'jpg', 'png', 'mov'])
        ->call('saveUpload')
        ->assertHasNoErrors();

    $row = AdminSetting::query()->find(1);

    expect($row->max_upload_size)->toBe(50);
    expect($row->allowed_file_types)->toBe(['jpeg', 'jpg', 'mov', 'pdf', 'png']);
});

it('rejects upload save when no file types are selected', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formUpload.allowed_file_types', [])
        ->call('saveUpload')
        ->assertHasErrors(['formUpload.allowed_file_types']);
});

it('rejects branding save when email signature is empty', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formBranding.email_signature', '')
        ->call('saveBranding')
        ->assertHasErrors(['formBranding.email_signature']);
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

it('rejects an invalid timezone on General save', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(SystemSettings::class)
        ->set('formGeneral.time_zone', 'NotARealZone')
        ->call('saveGeneral')
        ->assertHasErrors(['formGeneral.time_zone']);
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
