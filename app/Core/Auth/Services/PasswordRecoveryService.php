<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Auth\Contracts\IPasswordRecoveryService;
use App\Core\Auth\Exceptions\InvalidPasswordRecoveryInputException;
use App\Core\Auth\Exceptions\PasswordResetDeliveryException;
use App\Core\Auth\Exceptions\PasswordResetOtpException;
use App\Core\Auth\Exceptions\PasswordResetRateLimitException;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

final class PasswordRecoveryService implements IPasswordRecoveryService
{
    public const int MAX_OTP_SENDS_PER_HOUR = 3;

    public const int OTP_RATE_LIMIT_WINDOW = 3600;

    public const int OTP_EXPIRY_MINUTES = 10;

    public const int OTP_MAX_ATTEMPTS = 5;

    public const string RATE_LIMIT_MESSAGE = 'Too many requests. Please wait before trying again.';

    public const string WHATSAPP_DELIVERY_FAILURE_MESSAGE = 'We couldn\'t send a verification code right now. Please try again shortly.';

    public const int RECOVERY_INPUT_MIN_LENGTH = 3;

    public const int RECOVERY_INPUT_MAX_LENGTH = 80;

    private const string PHONE_PATTERN = '/^\+?[\d\s\-]{7,20}$/';

    private const string OTP_FORMAT_PATTERN = '/^\d{6}$/';

    public function __construct(
        private readonly IMessageChannel $channel,
        private readonly IAuditLogService $auditLogService,
    ) {
    }

    public function initiateRecovery(string $input): bool
    {
        $input = trim($input);

        if ($input === '') {
            return true;
        }

        $this->assertRecoveryInputValid($input);

        $isPhone = (bool) preg_match(self::PHONE_PATTERN, $input);

        if ($isPhone) {
            return $this->initiatePhoneRecovery($input);
        }

        return $this->initiateEmailRecovery($input);
    }

    public function verifyOtp(int $userId, string $otp): string
    {
        $this->assertOtpFormatValid($otp);

        /** @var User|null $user */
        $user = User::query()->find($userId);

        if ($user === null) {
            throw new PasswordResetOtpException('Invalid request.');
        }

        if ($user->otp_code === null || $user->otp_expires_at === null) {
            throw new PasswordResetOtpException('No active reset request. Please start again.');
        }

        if ($this->otpIsExpired($user->otp_expires_at)) {
            $this->clearOtpFields($user);

            throw new PasswordResetOtpException('Code expired. Please request a new one.');
        }

        $user->otp_attempts = ((int) $user->otp_attempts) + 1;

        if ($user->otp_attempts > self::OTP_MAX_ATTEMPTS) {
            $this->clearOtpFields($user);

            throw new PasswordResetOtpException('Too many attempts. Please request a new code.');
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
            throw new PasswordResetRateLimitException(self::RATE_LIMIT_MESSAGE);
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

        if ($phone === '' || ! $user->canRequestPasswordReset()) {
            return true;
        }

        $this->assertOtpSendAllowed($user);

        Log::debug('PasswordReset: reset requested', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'ip' => request()->ip(),
        ]);

        $plainOtp = (string) random_int(100000, 999999);
        $rateLimitKey = 'password-reset-otp:'.$user->id;
        $channel = 'whatsapp';

        try {
            DB::transaction(function () use ($user, $plainOtp, $phone): void {
                $user->forceFill([
                    'otp_code' => Hash::make($plainOtp),
                    'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
                    'otp_attempts' => 0,
                ])->save();

                $this->channel->send(new MessageData(
                    to: 'whatsapp:'.$phone,
                    body: '',
                    variables: ['1' => $plainOtp],
                    contentSid: (string) config('services.twilio.whatsapp_otp_template'),
                ));
            });
        } catch (MessageDeliveryException $e) {
            RateLimiter::clear($rateLimitKey);

            Log::error('OTP: delivery failed', [
                'user_id' => (int) $user->id,
                'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
                'channel' => $channel,
                'exception' => $e->getMessage(),
            ]);

            Log::error('PasswordReset: reset failed', [
                'user_id' => (int) $user->id,
                'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
                'exception' => $e->getMessage(),
            ]);

            $this->auditWhatsappDeliveryFailure($user, $channel, $e);

            throw new PasswordResetDeliveryException(self::WHATSAPP_DELIVERY_FAILURE_MESSAGE);
        }

        Log::debug('OTP: code generated and dispatched', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'channel' => $channel,
        ]);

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

        if ($this->userHasNoDeliverableEmail($user)) {
            return $this->skipRecoveryWithoutDeliverableEmail($user);
        }

        if (! $user->canRequestPasswordReset()) {
            return true;
        }

        $this->assertOtpSendAllowed($user);

        Log::debug('PasswordReset: reset requested', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact($email),
            'ip' => request()->ip(),
        ]);

        $plainOtp = (string) random_int(100000, 999999);
        $channel = 'email';

        DB::transaction(function () use ($user, $plainOtp): void {
            $user->forceFill([
                'otp_code' => Hash::make($plainOtp),
                'otp_expires_at' => now()->addMinutes(self::OTP_EXPIRY_MINUTES),
                'otp_attempts' => 0,
            ])->save();

            $user->notify(new ResetPasswordNotification($plainOtp));
        });

        Log::debug('OTP: code generated and dispatched', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) ($user->phone ?? $user->email)),
            'channel' => $channel,
        ]);

        session(['password_reset_user_id' => $user->id]);

        return true;
    }

    private function assertRecoveryInputValid(string $input): void
    {
        $length = strlen($input);

        if ($length < self::RECOVERY_INPUT_MIN_LENGTH || $length > self::RECOVERY_INPUT_MAX_LENGTH) {
            throw new InvalidPasswordRecoveryInputException(
                'Recovery input must be between '.self::RECOVERY_INPUT_MIN_LENGTH.' and '.self::RECOVERY_INPUT_MAX_LENGTH.' characters.',
            );
        }
    }

    private function assertOtpFormatValid(string $otp): void
    {
        if (! preg_match(self::OTP_FORMAT_PATTERN, $otp)) {
            throw new PasswordResetOtpException('Invalid code.');
        }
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

    private function userHasNoDeliverableEmail(User $user): bool
    {
        return trim((string) ($user->email ?? '')) === '';
    }

    private function skipRecoveryWithoutDeliverableEmail(User $user): bool
    {
        Log::info('PasswordReset: recovery skipped — no deliverable email on file', [
            'user_id' => $user->id,
            'ip' => request()->ip(),
        ]);

        $this->auditLogService->log(
            'password_recovery.no_email_on_file',
            $user,
            null,
            [],
            ['user_id' => (int) $user->id],
        );

        return true;
    }

    private function auditWhatsappDeliveryFailure(User $user, string $channel, MessageDeliveryException $exception): void
    {
        $this->auditLogService->log(
            'password_recovery.whatsapp_delivery_failed',
            $user,
            null,
            [],
            [
                'user_id' => (int) $user->id,
                'channel' => $channel,
                'exception' => $exception->getMessage(),
            ],
        );
    }
}
