<?php

declare(strict_types=1);

use App\Core\Auth\Services\PasswordRecoveryService;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

function startPasswordResetOtpSession(User $user, string $input): void
{
    Notification::fake();

    test()->post(route('password.email'), withTurnstile(['input' => $input]))
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class);
}

it('resend triggers a new OTP send using the same identifier', function (): void {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    startPasswordResetOtpSession($user, $user->email);

    Notification::fake();

    $response = test()->from(route('password.otp.show'))
        ->post(route('password.otp.resend'));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('status', 'If an account exists, a code has been sent.');

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('hits the existing OTP throttle after three sends in an hour', function (): void {
    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $rateLimitKey = 'password-reset-otp:'.$user->id;

    test()->post(route('password.email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    expect((int) RateLimiter::attempts($rateLimitKey))->toBe(1);

    for ($i = 0; $i < 2; $i++) {
        test()->from(route('password.otp.show'))
            ->post(route('password.otp.resend'))
            ->assertRedirect(route('password.otp.show'))
            ->assertSessionHas('status', 'If an account exists, a code has been sent.');
    }

    expect((int) RateLimiter::attempts($rateLimitKey))->toBe(PasswordRecoveryService::MAX_OTP_SENDS_PER_HOUR);

    $response = test()->from(route('password.otp.show'))
        ->post(route('password.otp.resend'));

    $response
        ->assertRedirect(route('password.otp.show'))
        ->assertSessionHas('error', 'Please wait before requesting another code.');

    expect((int) RateLimiter::attempts($rateLimitKey))->toBe(PasswordRecoveryService::MAX_OTP_SENDS_PER_HOUR);
});

it('does not reveal whether the identifier belongs to a real account on resend', function (): void {
    Notification::fake();

    test()->withSession(['password_reset_input' => 'unknown.user@theralink.test'])
        ->post(route('password.otp.resend'))
        ->assertRedirect(route('password.request'))
        ->assertSessionMissing('status')
        ->assertSessionMissing('error');

    Notification::assertNothingSent();
});

it('redirects resend to forgot password when the OTP session is missing', function (): void {
    $response = $this->post(route('password.otp.resend'));

    $response->assertRedirect(route('password.request'));
});

it('clears the stored recovery input after successful OTP verification', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'account_claimed_at' => now(),
    ]);

    $this->post(route('password.email'), withTurnstile(['input' => $user->email]))
        ->assertRedirect(route('password.otp.show'));

    Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user): bool {
        $verifyResponse = test()->post(route('password.otp.verify'), ['otp' => $notification->otp]);

        $verifyResponse
            ->assertRedirect()
            ->assertSessionMissing('password_reset_user_id')
            ->assertSessionMissing('password_reset_input');

        return true;
    });
});
