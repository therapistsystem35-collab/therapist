<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Booking rate limits (spec 15.2). The Actions enforce these directly because
 * the portal calls them from Livewire, where route throttles never run. The named
 * limiters in BookingServiceProvider use the same numbers for any route.
 *
 * OTP limits key on the phone hash alone and on the hashed IP alone, not on
 * the therapist: they exist to stop OTP pumping to one number, and a per
 * therapist key would multiply the allowance by the number of links.
 *
 * File match limits count failures only (spec 7.2 step 4 item 5): per phone hash
 * per therapist, and per hashed IP across therapists. When either is reached the
 * file number option is locked until the hour runs out.
 */
final class BookingRateLimits
{
    public const int OTP_PER_PHONE_PER_HOUR = 3;

    public const int OTP_PER_IP_PER_HOUR = 10;

    public const int SLOTS_PER_IP_PER_MINUTE = 60;

    public const int SUBMIT_PER_IP_PER_DAY = 3;

    public const int FILE_MATCH_FAILS_PER_PHONE_PER_HOUR = 5;

    public const int FILE_MATCH_FAILS_PER_IP_PER_HOUR = 10;

    /** Manage link views and cancels. The token is 288 random bits, this only stops hammering. */
    public const int MANAGE_PER_IP_PER_MINUTE = 30;

    private const int HOUR = 3600;

    private const int DAY = 86400;

    public static function ipHash(?string $ip): string
    {
        return hash('sha256', (string) ($ip ?? ''));
    }

    public static function otpPhoneKey(string $phoneHash): string
    {
        return 'booking-otp-send:phone:'.$phoneHash;
    }

    public static function otpIpKey(string $ipHash): string
    {
        return 'booking-otp-send:ip:'.$ipHash;
    }

    public static function otpCooldownKey(string $phoneHash): string
    {
        return 'booking-otp-send:cooldown:'.$phoneHash;
    }

    public static function slotsKey(string $ipHash): string
    {
        return 'booking-slots:ip:'.$ipHash;
    }

    public static function submitKey(string $ipHash): string
    {
        return 'booking-submit:ip:'.$ipHash;
    }

    public static function fileMatchPhoneKey(int $therapistId, string $phoneHash): string
    {
        return 'booking-file-match:phone:'.$therapistId.':'.$phoneHash;
    }

    public static function fileMatchIpKey(string $ipHash): string
    {
        return 'booking-file-match:ip:'.$ipHash;
    }

    /**
     * The IP alone is locked. Checked before the patient types anything, so the page can show the lock.
     */
    public static function fileMatchIpLocked(string $ipHash): bool
    {
        return RateLimiter::tooManyAttempts(self::fileMatchIpKey($ipHash), self::FILE_MATCH_FAILS_PER_IP_PER_HOUR);
    }

    public static function fileMatchLocked(int $therapistId, string $phoneHash, string $ipHash): bool
    {
        return self::fileMatchIpLocked($ipHash)
            || RateLimiter::tooManyAttempts(self::fileMatchPhoneKey($therapistId, $phoneHash), self::FILE_MATCH_FAILS_PER_PHONE_PER_HOUR);
    }

    public static function hitFileMatchFailure(int $therapistId, string $phoneHash, string $ipHash): void
    {
        RateLimiter::hit(self::fileMatchPhoneKey($therapistId, $phoneHash), self::HOUR);
        RateLimiter::hit(self::fileMatchIpKey($ipHash), self::HOUR);
    }

    public static function manageKey(string $ipHash): string
    {
        return 'booking-manage:ip:'.$ipHash;
    }

    public static function attemptManage(string $ipHash): bool
    {
        return RateLimiter::attempt(self::manageKey($ipHash), self::MANAGE_PER_IP_PER_MINUTE, fn (): bool => true, 60) !== false;
    }

    public static function cooldownSeconds(): int
    {
        return max(1, (int) config('booking.otp_resend_cooldown_seconds'));
    }

    /**
     * Seconds until another OTP may be sent, or 0 when allowed.
     */
    public static function otpRetryAfter(string $phoneHash, string $ipHash): int
    {
        $waits = [0];

        if (RateLimiter::tooManyAttempts(self::otpCooldownKey($phoneHash), 1)) {
            $waits[] = RateLimiter::availableIn(self::otpCooldownKey($phoneHash));
        }

        if (RateLimiter::tooManyAttempts(self::otpPhoneKey($phoneHash), self::OTP_PER_PHONE_PER_HOUR)) {
            $waits[] = RateLimiter::availableIn(self::otpPhoneKey($phoneHash));
        }

        if (RateLimiter::tooManyAttempts(self::otpIpKey($ipHash), self::OTP_PER_IP_PER_HOUR)) {
            $waits[] = RateLimiter::availableIn(self::otpIpKey($ipHash));
        }

        return max($waits);
    }

    public static function hitOtp(string $phoneHash, string $ipHash): void
    {
        RateLimiter::hit(self::otpCooldownKey($phoneHash), self::cooldownSeconds());
        RateLimiter::hit(self::otpPhoneKey($phoneHash), self::HOUR);
        RateLimiter::hit(self::otpIpKey($ipHash), self::HOUR);
    }

    /**
     * Slot listing: true and counted when allowed, false when limited.
     */
    public static function attemptSlots(string $ipHash): bool
    {
        return RateLimiter::attempt(self::slotsKey($ipHash), self::SLOTS_PER_IP_PER_MINUTE, fn (): bool => true, 60) !== false;
    }

    /**
     * Submit: true and counted when allowed, false when limited (3 per IP per day, spec 15.2).
     */
    public static function attemptSubmit(string $ipHash): bool
    {
        return RateLimiter::attempt(self::submitKey($ipHash), self::SUBMIT_PER_IP_PER_DAY, fn (): bool => true, self::DAY) !== false;
    }
}
