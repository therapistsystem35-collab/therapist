<?php

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password'.'.'.'request'));

    $response->assertStatus(200);
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), ['input' => $user->email])
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), ['input' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        $resetResponse = $this->get($verifyResponse->headers->get('Location'));

        $resetResponse->assertStatus(200);

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password'.'.'.'email'), ['input' => $user->email]);

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
        $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
        $verifyResponse->assertRedirect();

        preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);
        $token = $matches[1] ?? '';

        $response = $this->post(route('password'.'.'.'update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login', absolute: false));

        return true;
    });
});

test('phone recovery shows a friendly error when WhatsApp delivery fails', function () {
    $user = User::factory()->patient()->create([
        'phone' => '+96181995013',
        'email' => null,
        'account_claimed_at' => now(),
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldReceive('send')
        ->once()
        ->andThrow(new \App\Domains\Automation\Exceptions\MessageDeliveryException('WhatsApp delivery failed: rate limit'));

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), ['input' => $user->phone]);

    $response
        ->assertRedirect(route('password'.'.'.'request'))
        ->assertSessionHasErrors(['input'])
        ->assertSessionMissing('password_reset_user_id');

    expect($user->fresh()->otp_code)->toBeNull();
});

test('unknown phone returns generic response without otp session', function () {
    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), ['input' => '+96179999999']);

    $response
        ->assertRedirect(route('password'.'.'.'request'))
        ->assertSessionMissing('status')
        ->assertSessionMissing('password_reset_user_id');
});

test('verify otp without session redirects to forgot password', function () {
    $response = $this->post(route('password.otp.verify'), ['otp' => '123456']);

    $response->assertRedirect(route('password'.'.'.'request'));
});

test('verify otp page without session redirects to forgot password', function () {
    $response = $this->get(route('password.otp.show'));

    $response->assertRedirect(route('password'.'.'.'request'));
});

test('unactivated therapist receives generic response without revealing activation status', function () {
    $therapist = User::factory()->therapist()->create([
        'phone' => '+96170111222',
        'email' => 'unactivated.therapist@theralink.test',
        'account_claimed_at' => null,
    ]);

    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldNotReceive('send');

    Notification::fake();

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), ['input' => $therapist->phone]);

    $response
        ->assertRedirect(route('password'.'.'.'request'))
        ->assertSessionMissing('status')
        ->assertSessionMissing('password_reset_user_id');

    Notification::assertNothingSent();
    expect($therapist->fresh()->otp_code)->toBeNull();
});

test('activated therapist can request password recovery by phone', function () {
    $therapist = User::factory()->therapist()->create([
        'phone' => '+96170333444',
        'account_claimed_at' => now(),
    ]);

    TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $therapist->id]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldReceive('send')
        ->once();

    $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), ['input' => $therapist->phone])
        ->assertRedirect(route('password.otp.show'));
});

test('unactivated patient receives generic response without revealing activation status', function () {
    $patient = User::factory()->patient()->create([
        'phone' => '+96170555666',
        'email' => null,
        'account_claimed_at' => null,
    ]);

    $this->mock(\App\Domains\Automation\Interface\Channels\IMessageChannel::class)
        ->shouldNotReceive('send');

    $response = $this->from(route('password'.'.'.'request'))
        ->post(route('password'.'.'.'email'), ['input' => $patient->phone]);

    $response
        ->assertRedirect(route('password'.'.'.'request'))
        ->assertSessionMissing('status')
        ->assertSessionMissing('password_reset_user_id');

    expect($patient->fresh()->otp_code)->toBeNull();
});
