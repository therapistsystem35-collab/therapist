<?php

declare(strict_types=1);

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates the settings row and returns the admin profile', function (): void {
    expect(AdminSetting::query()->count())->toBe(0);

    $admin = User::factory()->admin()->create([
        'email' => 'settings.admin@example.test',
        'phone' => '+96170111222',
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/settings')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'formGeneral' => ['maintenance_mode', 'plans_purchase_enabled', 'waiting_list_enabled', 'whatsapp_reminders_enabled', 'login_turnstile_enabled'],
                'formNotifications' => ['payment_reminder', 'expiry_reminders'],
                'formActivationLimits' => ['activation_sends_per_therapist_per_hour', 'activation_sends_per_patient_per_15min'],
                'formProfile' => ['email', 'phone'],
                'phone_countries',
            ],
        ])
        ->assertJsonPath('data.formGeneral.maintenance_mode', false)
        ->assertJsonPath('data.formGeneral.plans_purchase_enabled', true)
        ->assertJsonPath('data.formGeneral.whatsapp_reminders_enabled', true)
        ->assertJsonPath('data.formNotifications.payment_reminder', true)
        ->assertJsonPath('data.formActivationLimits.activation_sends_per_therapist_per_hour', 30)
        ->assertJsonPath('data.formActivationLimits.activation_sends_per_patient_per_15min', 3)
        ->assertJsonPath('data.formProfile.email', 'settings.admin@example.test')
        ->assertJsonPath('data.formProfile.phone', '+96170111222');

    expect(AdminSetting::query()->count())->toBe(1)
        ->and(collect($this->actingAs($admin)->getJson('/api/admin/settings')->json('data.phone_countries'))->contains(fn (array $country): bool => $country['iso'] === 'LB'))->toBeTrue();
});

it('saves general settings, profile, activation limits, and the password', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'before.admin@example.test',
        'phone' => '+96170111222',
    ]);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/general', [
            'formGeneral' => [
                'maintenance_mode' => true,
                'plans_purchase_enabled' => false,
                'waiting_list_enabled' => true,
                'whatsapp_reminders_enabled' => false,
                'login_turnstile_enabled' => false,
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.maintenance_mode', true)
        ->assertJsonPath('data.login_turnstile_enabled', false)
        ->assertJsonPath('data.plans_purchase_enabled', false);

    expect(AdminSetting::query()->find(1)?->maintenance_mode)->toBeTrue()
        ->and(AdminSetting::query()->find(1)?->plans_purchase_enabled)->toBeFalse();

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/profile', [
            'formProfile' => [
                'email' => 'after.admin@example.test',
                'phone' => '+96170111222',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.email', 'after.admin@example.test')
        ->assertJsonPath('data.phone', '+96170111222');

    expect($admin->refresh()->email)->toBe('after.admin@example.test');

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/activation-limits', [
            'formActivationLimits' => [
                'activation_sends_per_therapist_per_hour' => 12,
                'activation_sends_per_patient_per_15min' => 2,
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.activation_sends_per_therapist_per_hour', 12)
        ->assertJsonPath('data.activation_sends_per_patient_per_15min', 2);

    expect(AdminSetting::query()->find(1)?->activation_sends_per_therapist_per_hour)->toBe(12);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/password', [
            'formPassword' => [
                'password' => 'first-new-password',
                'confirm_password' => 'first-new-password',
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(Hash::check('first-new-password', (string) $admin->refresh()->password))->toBeTrue();
});

it('saves the notification settings that the expiry reminders read', function (): void {
    $admin = User::factory()->admin()->create(['phone' => '+96170111222']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/notifications', [
            'formNotifications' => [
                'payment_reminder' => true,
                'expiry_reminders' => false,
            ],
        ])
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'payment_reminder' => true,
                'expiry_reminders' => false,
            ],
        ]);

    $row = AdminSetting::query()->firstOrFail();

    expect($row->expiry_reminders)->toBeFalse()
        ->and($row->payment_reminder)->toBeTrue();

    $this->actingAs($admin)
        ->getJson('/api/admin/settings')
        ->assertJsonPath('data.formNotifications.expiry_reminders', false);
});

it('rejects notification settings without both toggles', function (): void {
    $admin = User::factory()->admin()->create(['phone' => '+96170111222']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/notifications', [
            'formNotifications' => ['expiry_reminders' => 'not-a-boolean'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['formNotifications.payment_reminder', 'formNotifications.expiry_reminders']);
});

it('keeps the livewire field names on settings validation errors', function (): void {
    $admin = User::factory()->admin()->create([
        'phone' => '+96170111222',
    ]);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/general', [
            'formGeneral' => ['whatsapp_reminders_enabled' => 'not-a-boolean'],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['formGeneral.whatsapp_reminders_enabled']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/activation-limits', [
            'formActivationLimits' => [
                'activation_sends_per_therapist_per_hour' => 0,
                'activation_sends_per_patient_per_15min' => 2,
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['formActivationLimits.activation_sends_per_therapist_per_hour']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/password', [
            'formPassword' => [
                'password' => 'first-new-password',
                'confirm_password' => 'different-password',
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['formPassword.confirm_password']);
});

it('refuses settings and the database backup to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/settings')->assertForbidden();
    $this->actingAs($therapist)->putJson('/api/admin/settings/general', [])->assertForbidden();
    $this->actingAs($therapist)->putJson('/api/admin/settings/notifications', [])->assertForbidden();
    $this->actingAs($therapist)->putJson('/api/admin/settings/profile', [])->assertForbidden();
    $this->actingAs($therapist)->putJson('/api/admin/settings/activation-limits', [])->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/settings/database-backup')->assertForbidden();
});

it('redirects the settings page to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/settings')
        ->assertOk()->assertSee('id="root"', false);
});

it('saves the admin portal theme on the signed-in admin and serves it with the next page', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/theme', ['theme' => 'dark'])
        ->assertOk()
        ->assertJsonPath('data.theme', 'dark');

    expect($admin->refresh()->admin_panel_theme)->toBe('dark');

    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertOk()
        ->assertSee('data-theme="dark"', false);
});

it('refuses an unknown admin theme and keeps the admin theme to admins', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/theme', ['theme' => 'neon'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('theme');

    $this->actingAs(User::factory()->therapist()->create())
        ->putJson('/api/admin/settings/theme', ['theme' => 'dark'])
        ->assertForbidden();
});
