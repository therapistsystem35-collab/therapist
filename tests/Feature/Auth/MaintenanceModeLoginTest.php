<?php

declare(strict_types=1);

use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function seedMaintenanceModeForFeature(bool $enabled): void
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

function maintenanceLoginTherapist(array $attributes = []): User
{
    $user = User::factory()->therapist()->create($attributes);

    TherapistProfile::factory()->physicalTherapist()->create([
        'user_id' => $user->id,
        'subscription_ends_at' => now()->addDays(30),
    ]);

    return $user;
}

test('users can log in when maintenance mode is disabled', function () {
    seedMaintenanceModeForFeature(false);

    $user = maintenanceLoginTherapist();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasNoErrors()->assertRedirect('/physio-dashboard');
    $this->assertAuthenticatedAs($user);
});

test('the login page shows no maintenance notice when maintenance mode is off', function () {
    seedMaintenanceModeForFeature(false);

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('login-notice', false);
});

test('the login page stays open with a maintenance notice when maintenance mode is on', function () {
    seedMaintenanceModeForFeature(true);

    $this->get('/login')
        ->assertOk()
        ->assertSee('class="login-notice"', false)
        ->assertSee(MaintenanceModeService::BLOCKED_MESSAGE)
        ->assertDontSee('Only admins');
});

test('a therapist cannot log in during maintenance and no session is created', function () {
    seedMaintenanceModeForFeature(true);

    $user = maintenanceLoginTherapist();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasErrors(['email' => MaintenanceModeService::BLOCKED_MESSAGE]);
    $response->assertSessionMissing('login.id');
    $this->assertGuest();
});

test('a patient cannot log in by phone during maintenance and no session is created', function () {
    seedMaintenanceModeForFeature(true);

    $patient = User::factory()->patient()->create(['phone' => '+96171234567']);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => '+96171234567',
        'password' => 'password',
    ]));

    $response->assertSessionHasErrors(['email' => MaintenanceModeService::BLOCKED_MESSAGE]);
    $response->assertSessionMissing('login.id');
    $this->assertGuest();

    expect($patient->fresh()->account_claimed_at)->toBeNull();
});

test('a non-admin with 2FA is refused before the 2FA challenge during maintenance', function () {
    seedMaintenanceModeForFeature(true);

    $user = maintenanceLoginTherapist();
    $user->forceFill(User::factory()->withTwoFactor()->make()->only([
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
    ]))->save();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasErrors('email');
    $response->assertSessionMissing('login.id');
    $this->assertGuest();
});

test('any admin email can log in during maintenance', function (string $email) {
    seedMaintenanceModeForFeature(true);

    $admin = User::factory()->admin()->create(['email' => $email]);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $email,
        'password' => 'password',
    ]));

    $response->assertSessionHasNoErrors()->assertRedirect('/admin-dashboard');
    $this->assertAuthenticatedAs($admin);
})->with([
    'the seeded admin' => 'admin@example.com',
    'another admin' => 'clinic.owner@theralink.test',
]);

test('an admin with 2FA completes the challenge during maintenance', function () {
    seedMaintenanceModeForFeature(true);

    $admin = User::factory()->admin()->withTwoFactor()->create(['email' => 'second.admin@theralink.test']);

    $this->post(route('login.store'), withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    $this->get(route('two-factor.login'))->assertOk();

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect('/admin-dashboard');

    $this->assertAuthenticatedAs($admin);
});

test('a deactivated admin cannot log in during maintenance', function () {
    seedMaintenanceModeForFeature(true);

    $admin = User::factory()->admin()->create(['email' => 'off.admin@theralink.test', 'is_active' => false]);

    $this->post(route('login.store'), withTurnstile([
        'email' => $admin->email,
        'password' => 'password',
    ]))->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('a soft deleted admin cannot log in during maintenance', function () {
    seedMaintenanceModeForFeature(true);

    $admin = User::factory()->admin()->create(['email' => 'gone.admin@theralink.test']);
    $admin->delete();

    $this->post(route('login.store'), withTurnstile([
        'email' => 'gone.admin@theralink.test',
        'password' => 'password',
    ]))->assertSessionHasErrors('email');

    $this->assertGuest();
});
