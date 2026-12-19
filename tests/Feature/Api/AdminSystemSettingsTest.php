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
                'general' => ['maintenance_mode', 'plans_purchase_enabled', 'whatsapp_reminders_enabled', 'login_turnstile_enabled'],
                'notifications' => ['payment_reminder', 'expiry_reminders'],
                'activation_limits' => ['activation_sends_per_therapist_per_hour', 'activation_sends_per_patient_per_15min'],
                'profile' => ['email', 'phone'],
                'phone_countries',
            ],
        ])
        ->assertJsonMissingPath('data.general.waiting_list_enabled')
        ->assertJsonPath('data.general.maintenance_mode', false)
        ->assertJsonPath('data.general.plans_purchase_enabled', true)
        ->assertJsonPath('data.general.whatsapp_reminders_enabled', true)
        ->assertJsonPath('data.notifications.payment_reminder', true)
        ->assertJsonPath('data.activation_limits.activation_sends_per_therapist_per_hour', 30)
        ->assertJsonPath('data.activation_limits.activation_sends_per_patient_per_15min', 3)
        ->assertJsonPath('data.profile.email', 'settings.admin@example.test')
        ->assertJsonPath('data.profile.phone', '+96170111222');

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
            'maintenance_mode' => true,
            'plans_purchase_enabled' => false,
            'whatsapp_reminders_enabled' => false,
            'login_turnstile_enabled' => false,
        ])
        ->assertOk()
        ->assertJsonPath('data.maintenance_mode', true)
        ->assertJsonPath('data.login_turnstile_enabled', false)
        ->assertJsonPath('data.plans_purchase_enabled', false);

    expect(AdminSetting::query()->find(1)?->maintenance_mode)->toBeTrue()
        ->and(AdminSetting::query()->find(1)?->plans_purchase_enabled)->toBeFalse();

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/profile', [
            'email' => 'after.admin@example.test',
            'phone' => '+96170111222',
        ])
        ->assertOk()
        ->assertJsonPath('data.email', 'after.admin@example.test')
        ->assertJsonPath('data.phone', '+96170111222');

    expect($admin->refresh()->email)->toBe('after.admin@example.test');

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/activation-limits', [
            'activation_sends_per_therapist_per_hour' => 12,
            'activation_sends_per_patient_per_15min' => 2,
        ])
        ->assertOk()
        ->assertJsonPath('data.activation_sends_per_therapist_per_hour', 12)
        ->assertJsonPath('data.activation_sends_per_patient_per_15min', 2);

    expect(AdminSetting::query()->find(1)?->activation_sends_per_therapist_per_hour)->toBe(12);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/password', [
            'password' => 'first-new-password',
            'confirm_password' => 'first-new-password',
        ])
        ->assertOk()
        ->assertJsonPath('data.updated', true);

    expect(Hash::check('first-new-password', (string) $admin->refresh()->password))->toBeTrue();
});

it('saves the notification settings that the expiry reminders read', function (): void {
    $admin = User::factory()->admin()->create(['phone' => '+96170111222']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/notifications', [
            'payment_reminder' => true,
            'expiry_reminders' => false,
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
        ->assertJsonPath('data.notifications.expiry_reminders', false);
});

it('rejects notification settings without both toggles', function (): void {
    $admin = User::factory()->admin()->create(['phone' => '+96170111222']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/notifications', [
            'expiry_reminders' => 'not-a-boolean',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payment_reminder', 'expiry_reminders']);
});

it('keeps the livewire field names on settings validation errors', function (): void {
    $admin = User::factory()->admin()->create([
        'phone' => '+96170111222',
    ]);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/general', [
            'whatsapp_reminders_enabled' => 'not-a-boolean',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['whatsapp_reminders_enabled']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/activation-limits', [
            'activation_sends_per_therapist_per_hour' => 0,
            'activation_sends_per_patient_per_15min' => 2,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['activation_sends_per_therapist_per_hour']);

    $this->actingAs($admin)
        ->putJson('/api/admin/settings/password', [
            'password' => 'first-new-password',
            'confirm_password' => 'different-password',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['confirm_password']);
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

it('asks for the admin password before any database backup runs', function (): void {
    $admin = User::factory()->admin()->create(['password' => Hash::make('right-secret')]);
    $dump = Mockery::mock(\App\Core\Backup\Services\DatabaseDumpService::class);
    $dump->shouldNotReceive('createEncryptedDump');
    app()->instance(\App\Core\Backup\Services\DatabaseDumpService::class, $dump);

    $this->actingAs($admin)->postJson('/api/admin/settings/database-backup')
        ->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->actingAs($admin)->postJson('/api/admin/settings/database-backup', ['password' => 'wrong-secret'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('runs one database backup at a time', function (): void {
    $admin = User::factory()->admin()->create(['password' => Hash::make('right-secret')]);
    $dump = Mockery::mock(\App\Core\Backup\Services\DatabaseDumpService::class);
    $dump->shouldNotReceive('createEncryptedDump');
    app()->instance(\App\Core\Backup\Services\DatabaseDumpService::class, $dump);

    $held = \Illuminate\Support\Facades\Cache::lock('database-backup:manual', 60);
    expect($held->get())->toBeTrue();

    $this->actingAs($admin)->postJson('/api/admin/settings/database-backup', ['password' => 'right-secret'])
        ->assertStatus(409);

    $held->release();
});

it('releases the backup lock once the dump is made', function (): void {
    $admin = User::factory()->admin()->create(['password' => Hash::make('right-secret')]);
    $path = tempnam(sys_get_temp_dir(), 'backup-test');
    file_put_contents($path, 'encrypted');
    $dump = Mockery::mock(\App\Core\Backup\Services\DatabaseDumpService::class);
    $dump->shouldReceive('createEncryptedDump')->once()->andReturn($path);
    app()->instance(\App\Core\Backup\Services\DatabaseDumpService::class, $dump);

    $this->actingAs($admin)->post('/api/admin/settings/database-backup', ['password' => 'right-secret'])
        ->assertOk();

    expect(\Illuminate\Support\Facades\Cache::lock('database-backup:manual', 1)->get())->toBeTrue();
});
