<?php

declare(strict_types=1);

use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;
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
}

beforeEach(function () {
    config()->set('maintenance.super_admin_emails', ['admin@example.com']);
});

test('users can log in when maintenance mode is disabled', function () {
    seedMaintenanceModeForFeature(false);

    $user = User::factory()->therapist()->create();

    \App\Domains\Therapists\Models\TherapistProfile::factory()
        ->physicalTherapist()
        ->create(['user_id' => $user->id]);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});

test('users cannot log in when maintenance mode is enabled', function () {
    seedMaintenanceModeForFeature(true);

    $user = User::factory()->create([
        'email' => 'therapist@example.com',
    ]);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('super admin bypass email can log in when maintenance mode is enabled', function () {
    seedMaintenanceModeForFeature(true);

    $user = User::factory()->admin()->create([
        'email' => 'admin@example.com',
    ]);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertSessionHasNoErrors();
    $this->assertAuthenticated();
});
