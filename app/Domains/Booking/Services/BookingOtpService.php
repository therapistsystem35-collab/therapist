<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\DTO\SendBookingOtpResult;
use App\Domains\Booking\DTO\VerifyBookingOtpResult;
use App\Domains\Booking\Jobs\SendBookingOtpJob;
use App\Domains\Booking\Repositories\BookingOtpRepository;
use App\Domains\Booking\Support\BookingDigits;
use App\Domains\Booking\Support\BookingPhone;
use App\Domains\Booking\Support\BookingRateLimits;
use App\Domains\Booking\Support\SessionPhone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * One-time codes for the public booking flow, only used when booking.otp_enabled
 * is on (spec 7.4, 16.8). Same shape as PasswordRecoveryService: random_int,
 * Hash::make, TTL, attempts.
 *
 * The plain code exists only in this process and in the encrypted queued job.
 * It is never logged, audited or put in an exception message.
 */
final class BookingOtpService
{
    public const string SESSION_PREFIX = 'booking.verified.';

    public const string TEST_CODE = '123456';

    public function __construct(
        private readonly BookingOpenState $openState,
        private readonly BookingOtpRepository $otps,
        private readonly BookingPhoneStanding $standing,
    ) {}

    /**
     * Everything after the bot checks and phone parsing, in spec order:
     * booking open (including a booking OTP template for the patient's
     * language), rate limits, invalidate, create, dispatch. Shared by
     * SubmitBookingDetailsAction and the booking:test-otp command.
     *
     * Nothing is answered about a phone before its code is proved (spec 15.4 item
     * 1.4). A blocked number is answered "sent" like any other but gets no code, so
     * it can never book; the send still counts toward the per phone and IP limits.
     */
    public function issue(int $therapistId, BookingPhone $phone, string $ipHash): SendBookingOtpResult
    {
        $settings = $this->openState->openSettings($therapistId);

        if ($settings === null) {
            return new SendBookingOtpResult(SendBookingOtpResult::UNAVAILABLE);
        }

        $wait = BookingRateLimits::otpRetryAfter($phone->hash, $ipHash);

        if ($wait > 0) {
            return new SendBookingOtpResult(SendBookingOtpResult::RATE_LIMITED, $wait);
        }

        BookingRateLimits::hitOtp($phone->hash, $ipHash);

        // A blocked number is never sent a code. Everything else (the row, wrong and expired answers,
        // limits) is the same as for any number, so nothing says who is blocked.
        $blocked = $this->standing->refused($therapistId, $phone->hash);
        $code = (! $blocked ? $this->testCode() : null) ?? (string) random_int(100000, 999999);
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($therapistId, $phone, $code, $now, $blocked): void {
            $this->otps->invalidateActive($therapistId, $phone->hash, $now);
            $this->otps->create(
                $therapistId,
                $phone->hash,
                Hash::make($code),
                $now->addMinutes($this->ttlMinutes()),
                $now,
            );

            // The test code is a constant the tester already knows: nothing is sent.
            if (! $blocked && $this->testCode() === null) {
                SendBookingOtpJob::dispatch($phone->e164, $code)->afterCommit();
            }
        });

        return SendBookingOtpResult::sent();
    }

    public function verify(int $therapistId, BookingPhone $phone, string $code): VerifyBookingOtpResult
    {
        $code = BookingDigits::toAscii(trim($code));

        $result = DB::transaction(function () use ($therapistId, $phone, $code): VerifyBookingOtpResult {
            $now = CarbonImmutable::now();
            $otp = $this->otps->newestActiveForUpdate($therapistId, $phone->hash, $now);

            if ($otp === null) {
                return new VerifyBookingOtpResult(VerifyBookingOtpResult::EXPIRED_OR_MISSING);
            }

            // Too many wrong codes this hour, whichever code they were for: this one is not even looked at.
            if (BookingRateLimits::otpWrongLocked($phone->hash)) {
                return new VerifyBookingOtpResult(VerifyBookingOtpResult::TOO_MANY);
            }

            $max = $this->maxAttempts();

            if ((int) $otp->attempts >= $max) {
                $otp->invalidated_at = $now->setTimezone((string) config('app.timezone'));
                $this->otps->save($otp);

                return new VerifyBookingOtpResult(VerifyBookingOtpResult::LOCKED);
            }

            if (preg_match('/^\d{6}$/', $code) === 1 && Hash::check($code, (string) $otp->code_hash)) {
                $otp->verified_at = $now->setTimezone((string) config('app.timezone'));
                $this->otps->save($otp);

                return new VerifyBookingOtpResult(VerifyBookingOtpResult::VERIFIED);
            }

            BookingRateLimits::hitOtpWrong($phone->hash);
            $otp->attempts = (int) $otp->attempts + 1;

            if ($otp->attempts >= $max) {
                $otp->invalidated_at = $now->setTimezone((string) config('app.timezone'));
                $this->otps->save($otp);

                return new VerifyBookingOtpResult(VerifyBookingOtpResult::LOCKED);
            }

            $this->otps->save($otp);

            return new VerifyBookingOtpResult(VerifyBookingOtpResult::WRONG_CODE, $max - $otp->attempts);
        });

        if ($result->isVerified()) {
            $this->rememberVerified($therapistId, $phone);
        }

        return $result;
    }

    // ─── Verified session (spec 7.4) ─────────────────────────────────────────

    public function verifiedPhone(int $therapistId): ?SessionPhone
    {
        $stored = session()->get($this->sessionKey($therapistId));

        if (! is_array($stored) || ! isset($stored['phone_hash'], $stored['e164'], $stored['expires_at'])) {
            return null;
        }

        $expiresAt = CarbonImmutable::createFromTimestamp((int) $stored['expires_at']);

        if ($expiresAt->lte(CarbonImmutable::now())) {
            $this->forgetVerified($therapistId);

            return null;
        }

        return new SessionPhone($therapistId, (string) $stored['phone_hash'], (string) $stored['e164'], otpVerified: true);
    }

    public function forgetVerified(int $therapistId): void
    {
        session()->forget($this->sessionKey($therapistId));
    }

    private function rememberVerified(int $therapistId, BookingPhone $phone): void
    {
        session()->put($this->sessionKey($therapistId), [
            'phone_hash' => $phone->hash,
            'e164' => $phone->e164,
            'expires_at' => CarbonImmutable::now()->addMinutes(max(1, (int) config('booking.verified_session_minutes')))->getTimestamp(),
        ]);
    }

    private function sessionKey(int $therapistId): string
    {
        return self::SESSION_PREFIX.$therapistId;
    }

    /**
     * The fixed code of BOOKING_TEST_OTP, or null. Both gates must hold: the flag and a local or testing env.
     */
    private function testCode(): ?string
    {
        return (bool) config('booking.test_otp') && app()->environment(['local', 'testing']) ? self::TEST_CODE : null;
    }

    private function ttlMinutes(): int
    {
        return max(1, (int) config('booking.otp_ttl_minutes'));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('booking.otp_max_attempts'));
    }
}
