<?php

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Laravel\Fortify\Features;

test('login screen can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->therapist()->create();

    TherapistProfile::factory()
        ->physicalTherapist()
        ->create(['user_id' => $user->id]);

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/physio-dashboard');

    $this->assertAuthenticated();
});

test('therapists without a physio profile cannot access the physio dashboard after login', function () {
    $user = User::factory()->therapist()->create();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response
        ->assertRedirect('/login')
        ->assertSessionHas('error');

    $this->assertGuest();
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'wrong-password',
    ]));

    $response->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});

test('users with two factor enabled are redirected to two factor challenge', function () {
    if (! Features::canManageTwoFactorAuthentication()) {
        $this->markTestSkipped('Two-factor authentication is not enabled.');
    }

    Features::twoFactorAuthentication([
        'confirm' => true,
        'confirmPassword' => true,
    ]);

    $user = User::factory()->withTwoFactor()->create();

    $response = $this->post(route('login.store'), withTurnstile([
        'email' => $user->email,
        'password' => 'password',
    ]));

    $response->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect('/login');

    $this->assertGuest();
});
