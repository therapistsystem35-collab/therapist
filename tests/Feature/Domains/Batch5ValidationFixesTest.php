<?php

declare(strict_types=1);

use App\Core\Auth\Actions\InitiatePasswordRecoveryAction;
use App\Core\Auth\Actions\VerifyPasswordResetOtpAction;
use App\Core\Auth\Exceptions\InvalidPasswordRecoveryInputException;
use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Services\PasswordRecoveryService;
use App\Core\Auth\Services\ResetUserPassword;
use App\Domains\PatientPortal\Actions\ActivateAccountAction;
use App\Domains\PatientPortal\DTO\ActivateAccountData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Users\Models\User;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function batch5LongString(int $length): string
{
    return Str::repeat('a', $length);
}

describe('Batch 5 — LoginRequest max length', function (): void {
    it('rejects credential input longer than 255 characters', function (): void {
        $response = $this->from('/login')->post('/login', withTurnstile([
            'email' => batch5LongString(256),
            'password' => 'password',
        ]));

        $response->assertSessionHasErrors(['email']);
    });

    it('rejects password input longer than 255 characters', function (): void {
        $response = $this->from('/login')->post('/login', withTurnstile([
            'email' => 'user@theralink.test',
            'password' => batch5LongString(256),
        ]));

        $response->assertSessionHasErrors(['password']);
    });
});

describe('Batch 5 — PasswordRecoveryService input guard', function (): void {
    it('rejects recovery input shorter than 3 characters at the service layer', function (): void {
        expect(fn () => app(InitiatePasswordRecoveryAction::class)->execute('ab'))
            ->toThrow(InvalidPasswordRecoveryInputException::class);
    });

    it('rejects recovery input longer than 80 characters at the service layer', function (): void {
        expect(fn () => app(InitiatePasswordRecoveryAction::class)->execute(batch5LongString(81)))
            ->toThrow(InvalidPasswordRecoveryInputException::class);
    });

    it('still allows whitespace-only input to return silently for enumeration safety', function (): void {
        expect(app(InitiatePasswordRecoveryAction::class)->execute('   '))->toBeTrue();
    });
});

describe('Batch 5 — PasswordRecoveryService OTP format guard', function (): void {
    it('rejects non-numeric OTP before attempt accounting', function (): void {
        $user = User::factory()->create([
            'otp_code' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(PasswordRecoveryService::OTP_EXPIRY_MINUTES),
            'otp_attempts' => 0,
        ]);

        expect(fn () => app(VerifyPasswordResetOtpAction::class)->execute((int) $user->id, 'abcdef'))
            ->toThrow(PasswordResetOtpException::class, 'Invalid code.');

        expect($user->fresh()->otp_attempts)->toBe(0);
    });

    it('rejects OTP with fewer than six digits at the service layer', function (): void {
        $user = User::factory()->create([
            'otp_code' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(PasswordRecoveryService::OTP_EXPIRY_MINUTES),
            'otp_attempts' => 0,
        ]);

        expect(fn () => app(VerifyPasswordResetOtpAction::class)->execute((int) $user->id, '12345'))
            ->toThrow(PasswordResetOtpException::class, 'Invalid code.');

        expect($user->fresh()->otp_attempts)->toBe(0);
    });
});

describe('Batch 5 — PasswordValidationRules max length', function (): void {
    it('rejects OTP recovery passwords longer than 255 characters', function (): void {
        Notification::fake();

        $user = User::factory()->create([
            'account_claimed_at' => now(),
        ]);

        $this->post(route('password.email'), withTurnstile(['input' => $user->email]))
            ->assertRedirect(route('password.otp.show'));

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user): bool {
            $verifyResponse = $this->post(route('password.otp.verify'), ['otp' => $notification->otp]);
            $verifyResponse->assertRedirect();

            preg_match('#/reset-password/([^?]+)#', (string) $verifyResponse->headers->get('Location'), $matches);
            $token = $matches[1] ?? '';

            $response = $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
                ->post(route('password.update'), [
                    'token' => $token,
                    'email' => $user->email,
                    'password' => batch5LongString(256),
                    'password_confirmation' => batch5LongString(256),
                ]);

            $response->assertSessionHasErrors(['password']);

            return true;
        });
    });

    it('rejects activation passwords longer than 255 characters', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112299']);
        $url = app(IAccountActivationService::class)->issueActivationUrl($user);
        $token = (string) str($url)->afterLast('/activate/');
        $longPassword = batch5LongString(256);

        expect(fn () => app(ActivateAccountAction::class)->execute(new ActivateAccountData(
            token: $token,
            password: $longPassword,
            passwordConfirmation: $longPassword,
        )))->toThrow(ValidationException::class);
    });

    it('rejects activation passwords shorter than eight characters', function (): void {
        $user = User::factory()->patient()->create(['phone' => '+96171112300']);
        $url = app(IAccountActivationService::class)->issueActivationUrl($user);
        $token = (string) str($url)->afterLast('/activate/');

        expect(fn () => app(ActivateAccountAction::class)->execute(new ActivateAccountData(
            token: $token,
            password: 'short',
            passwordConfirmation: 'short',
        )))->toThrow(ValidationException::class);
    });
});

describe('Batch 5 — activation token robustness regression', function (): void {
    it('returns 404 for an unknown activation token on GET and POST', function (): void {
        $this->get('/activate/notvalidtoken123')->assertNotFound();

        $this->post('/activate/notvalidtoken123', withTurnstile([
            'password' => 'SecurePass1!',
            'password_confirmation' => 'SecurePass1!',
        ]))->assertNotFound();
    });
});

describe('Batch 5 — ResetUserPassword max length', function (): void {
    it('rejects passwords longer than 255 characters via ResetUserPassword', function (): void {
        $user = User::factory()->create();

        expect(fn () => app(ResetUserPassword::class)->reset($user, [
            'password' => batch5LongString(256),
            'password_confirmation' => batch5LongString(256),
        ]))->toThrow(ValidationException::class);
    });
});
