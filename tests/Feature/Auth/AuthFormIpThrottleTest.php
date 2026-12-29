<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;

/*
|--------------------------------------------------------------------------
| Per IP limits on the unauthenticated recovery and activation forms (routes/web.php,
| FortifyServiceProvider). The per account limits stay in PasswordRecoveryService; these stop one
| network from spraying many accounts. A throttled post gets the forms' usual error banner.
|--------------------------------------------------------------------------
*/

const AUTH_THROTTLED = 'Too many attempts from this network. Please wait a few minutes and try again.';

it('limits forgot-password sends per IP across different accounts, with the form banner', function (): void {
    Notification::fake();

    // Unknown addresses: each one passes the per account limit, only the IP limit can stop them.
    for ($i = 0; $i < 15; $i++) {
        test()->from(route('password.request'))
            ->post(route('password.email'), withTurnstile(['input' => "nobody{$i}@example.test"]))
            ->assertSessionMissing('error');
    }

    test()->from(route('password.request'))
        ->post(route('password.email'), withTurnstile(['input' => 'one-more@example.test']))
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('error', AUTH_THROTTLED);

    // Another network is not affected.
    test()->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->from(route('password.request'))
        ->post(route('password.email'), withTurnstile(['input' => 'other-net@example.test']))
        ->assertSessionMissing('error');
});

it('answers the SPA with the same banner as JSON when throttled', function (): void {
    Notification::fake();

    for ($i = 0; $i < 15; $i++) {
        test()->postJson(route('password.email'), withTurnstile(['input' => "spa{$i}@example.test"]));
    }

    test()->from(route('password.request'))
        ->postJson(route('password.email'), withTurnstile(['input' => 'spa-last@example.test']))
        ->assertOk()
        ->assertJsonPath('error', AUTH_THROTTLED);
});

it('limits reset code checks per IP', function (): void {
    for ($i = 0; $i < 20; $i++) {
        test()->from(route('password.otp.show'))
            ->post(route('password.otp.verify'), ['otp' => '123456'])
            ->assertSessionHas('error', 'Invalid code.');
    }

    test()->from(route('password.otp.show'))
        ->post(route('password.otp.verify'), ['otp' => '123456'])
        ->assertSessionHas('error', AUTH_THROTTLED);
});

it('limits activation submits per IP, as a password field error', function (): void {
    for ($i = 0; $i < 20; $i++) {
        test()->post(route('activate.store', ['token' => 'unknownToken'.$i]), []);
    }

    test()->from('/activate/unknownTokenX')
        ->post(route('activate.store', ['token' => 'unknownTokenX']), [])
        ->assertRedirect('/activate/unknownTokenX')
        ->assertSessionHasErrors(['password' => AUTH_THROTTLED]);

    test()->postJson(route('activate.store', ['token' => 'unknownTokenY']), [])
        ->assertStatus(422)
        ->assertJsonPath('errors.password.0', AUTH_THROTTLED);
});
