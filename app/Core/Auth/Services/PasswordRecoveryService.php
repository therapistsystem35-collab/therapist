<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Auth\Contracts\IPasswordRecoveryService;
use App\Core\Auth\Exceptions\PasswordResetNoEmailException;
use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Exceptions\PasswordResetRateLimitException;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

final class PasswordRecoveryService implements IPasswordRecoveryService
{
    public const int MAX_OTP_SENDS_PER_HOUR = 3;

    public const int OTP_RATE_LIMIT_WINDOW = 3600;

    public const int OTP_EXPIRY_MINSUTES = 10;

    public const int OTP_MAX_ATTEMPTS = 5;

    private const string PHONE_PATTERN = '/^\+?[\d\s\-]{7,20}$/';

    public function __construct(
        private readonly IMessageChannel $channel,
    ) {
    }

    public function initiateRecovery(string $input): bool
    {
        $input = trim($input);

        if ($input === '') {
            return true;
        }

        $isPhone = (bool) preg_match(self::PHONE_PATTERN, $input);

        if ($isPhone) {
            return $this->initiatePhoneRecovery($input);
        }

        return $this->initiateEmailRecovery($input);
    }

    public function verifyOtp(int $userId, string $otp): string
    {
        /** @var User|null $user */
        $user = User::query()->find($userId);

        if ($user === null || $user->otp_code === null) {
            throw new PasswordResetOtpException('Invalid code.');
        }

        $user->otp_attempts = ((int) $user->otp_attempts) + 1;

        if ($user->otp_attempts >= self::OTP_MAX_ATTEMPTS) {
            $this->clearOtpFields($user);

            throw new PasswordResetOtpException('Too many attempts. Request a new code.');
        }

        if ($this->otpIsExpired($user->otp_expires_at)) {
            $this->clearOtpFields($user);

            throw new PasswordResetOtpException('Code expired.');
        }

        if (! Hash::check($otp, (string) $user->otp_code)) {
            $user->save();

            throw new PasswordResetOtpException('Invalid code.');
        }

        $this->clearOtpFields($user);

        return Password::broker(config('fortify.passwords'))->createToken($user);
    }

    public function assertOtpSendAllowed(User $user): void
    {
        $rateLimitKey = 'password-reset-otp:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_OTP_SENDS_PER_HOUR)) {
            throw new PasswordResetRateLimitException('Please wait before requesting another code.');
        }

        RateLimiter::hit($rateLimitKey, self::OTP_RATE_LIMIT_WINDOW);
    }

    private function initiatePhoneRecovery(string $input): bool
    {
        $user = UserCredentialGuard::findAuthenticatableByPhone($input);

        if ($user === null || $user->trashed()) {
            return true;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return true;
        }

        $this->assertOtpSendAllowed($user);

        $plainOtp = (string) random_int(100000, 999999);

        DB::transaction(function () use ($user, $plainOtp, $phone): void {
            $user->forceFill([
                'otp_code' => Hash::make($plainOtp),
                'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINSUTES),
                'otp_attempts' => 0,
            ])->save();

            $this->channel->send(new MessageData(
                to: 'whatsapp:'.$phone,
                body: '',
                variables: ['1' => $plainOtp],
                contentSid: (string) config('services.twilio.whatsapp_otp_template'),
            ));
        });

        session(['password_reset_user_id' => $user->id]);

        return true;
    }

    private function initiateEmailRecovery(string $input): bool
    {
        $email = strtolower($input);
        $user = UserCredentialGuard::findAuthenticatableByEmail($email);

        if ($user === null || $user->trashed()) {
            return true;
        }

        if (trim((string) ($user->email ?? '')) === '') {
            throw new PasswordResetNoEmailException('No account linked to this email. Try your phone number.');
        }

        Password::broker(config('fortify.passwords'))->sendResetLink(['email' => $user->email]);

        return true;
    }

    private function clearOtpFields(User $user): void
    {
        $user->forceFill([
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
        ])->save();
    }

    private function otpIsExpired(mixed $expiresAt): bool
    {
        if ($expiresAt === null) {
            return true;
        }

        if ($expiresAt instanceof Carbon) {
            return $expiresAt->isPast();
        }

        return Carbon::parse($expiresAt)->isPast();
    }
}
