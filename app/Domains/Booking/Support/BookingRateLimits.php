<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Booking rate limits (spec 15.2). The Actions enforce these directly because the portal calls them
 * from its own API actions, where route throttles never run. Every number lives in config/booking.php.
 *
 * Submit limits count what was created, not what was tried. A submit takes its place in the counter
 * first (an atomic increment) and gives it back when it ends in anything but a created request, so
 * two simultaneous submits can never both pass a limit that has one place left. The attempts limit
 * is the exception: it counts every submit that got past the form checks and never gives back.
 *
 * OTP limits key on the phone hash alone and on the hashed IP alone, not on the therapist: they
 * exist to stop OTP pumping to one number, and a per therapist key would multiply the allowance by
 * the number of links.
 *
 * File match limits count failures only (spec 7.2 step 4 item 5): per phone hash per therapist, and
 * per hashed IP across therapists. When either is reached the file number option is locked until
 * the hour runs out.
 */
final class BookingRateLimits
{
    private const int HOUR = 3600;

    private const int DAY = 86400;

    /**
     * HMAC-SHA256 of the IP under BOOKING_IP_HASH_KEY, the same way `phone_hash` is made. It is the
     * stored `booking_requests.ip_hash` and the IP part of every limit key below.
     */
    public static function ipHash(?string $ip): string
    {
        $key = (string) config('booking.ip_hash_key');

        if ($key === '') {
            throw new RuntimeException('BOOKING_IP_HASH_KEY is not set. Set it in .env before using online booking.');
        }

        return hash_hmac('sha256', (string) ($ip ?? ''), $key);
    }

    /**
     * The same HMAC as ipHash(), shaped for `audit_logs.ip_address` (45 characters): "h:" and the 32 bytes in
     * base64url. A public booking event stores this instead of the visitor's IP (AuditLogService
     * `hashClientIp`). bin2hex() of the decoded part is the row's `booking_requests.ip_hash`, so the two can
     * still be matched.
     */
    public static function auditIpHash(?string $ip): string
    {
        return 'h:'.rtrim(strtr(base64_encode((string) hex2bin(self::ipHash($ip))), '+/', '-_'), '=');
    }

    public static function otpPhoneKey(string $phoneHash): string
    {
        return 'booking-otp-send:phone:'.$phoneHash;
    }

    public static function otpWrongKey(string $phoneHash): string
    {
        return 'booking-otp-wrong:phone:'.$phoneHash;
    }

    public static function otpWrongLocked(string $phoneHash): bool
    {
        return RateLimiter::tooManyAttempts(self::otpWrongKey($phoneHash), self::limit('otp_wrong_per_phone_per_hour'));
    }

    public static function hitOtpWrong(string $phoneHash): void
    {
        RateLimiter::hit(self::otpWrongKey($phoneHash), self::HOUR);
    }

    public static function otpPhoneDayKey(string $phoneHash): string
    {
        return 'booking-otp-send:phone-day:'.$phoneHash;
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

    public static function attemptsKey(string $ipHash): string
    {
        return 'booking-attempts:ip:'.$ipHash;
    }

    public static function createdIpKey(string $ipHash): string
    {
        return 'booking-created:ip:'.$ipHash;
    }

    public static function createdPhoneKey(string $phoneHash): string
    {
        return 'booking-created:phone:'.$phoneHash;
    }

    /** Per phone across all therapists: the booking code belongs to the account, not to one therapist. */
    public static function fileMatchPhoneKey(string $phoneHash): string
    {
        return 'booking-file-match:phone:'.$phoneHash;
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
        return RateLimiter::tooManyAttempts(self::fileMatchIpKey($ipHash), self::limit('file_match_fails_per_ip_per_hour'));
    }

    public static function fileMatchLocked(string $phoneHash, string $ipHash): bool
    {
        return self::fileMatchIpLocked($ipHash)
            || RateLimiter::tooManyAttempts(self::fileMatchPhoneKey($phoneHash), self::limit('file_match_fails_per_phone_per_hour'));
    }

    public static function hitFileMatchFailure(string $phoneHash, string $ipHash): void
    {
        RateLimiter::hit(self::fileMatchPhoneKey($phoneHash), self::HOUR);
        RateLimiter::hit(self::fileMatchIpKey($ipHash), self::HOUR);
    }

    public static function manageKey(string $ipHash): string
    {
        return 'booking-manage:ip:'.$ipHash;
    }

    public static function attemptManage(string $ipHash): bool
    {
        return RateLimiter::attempt(self::manageKey($ipHash), self::limit('manage_per_ip_per_minute'), fn (): bool => true, 60) !== false;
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

        if (RateLimiter::tooManyAttempts(self::otpPhoneKey($phoneHash), self::limit('otp_per_phone_per_hour'))) {
            $waits[] = RateLimiter::availableIn(self::otpPhoneKey($phoneHash));
        }

        if (RateLimiter::tooManyAttempts(self::otpPhoneDayKey($phoneHash), self::limit('otp_per_phone_per_day'))) {
            $waits[] = RateLimiter::availableIn(self::otpPhoneDayKey($phoneHash));
        }

        if (RateLimiter::tooManyAttempts(self::otpIpKey($ipHash), self::limit('otp_per_ip_per_hour'))) {
            $waits[] = RateLimiter::availableIn(self::otpIpKey($ipHash));
        }

        return max($waits);
    }

    public static function hitOtp(string $phoneHash, string $ipHash): void
    {
        RateLimiter::hit(self::otpCooldownKey($phoneHash), self::cooldownSeconds());
        RateLimiter::hit(self::otpPhoneKey($phoneHash), self::HOUR);
        RateLimiter::hit(self::otpPhoneDayKey($phoneHash), self::DAY);
        RateLimiter::hit(self::otpIpKey($ipHash), self::HOUR);
    }

    /**
     * Slot listing: true and counted when allowed, false when limited.
     */
    public static function attemptSlots(string $ipHash): bool
    {
        return RateLimiter::attempt(self::slotsKey($ipHash), self::limit('slots_per_ip_per_minute'), fn (): bool => true, 60) !== false;
    }

    /**
     * Every submit that got past the form checks, per IP per hour. Never given back.
     */
    public static function spendAttempt(string $ipHash): bool
    {
        return self::spend(self::attemptsKey($ipHash), self::limit('submit_attempts_per_ip_per_hour'), self::HOUR);
    }

    public static function attemptRetryAfter(string $ipHash): int
    {
        return RateLimiter::availableIn(self::attemptsKey($ipHash));
    }

    /**
     * A place in the created bookings per IP per day. Give it back with refundCreatedIp() unless a
     * request was created.
     */
    public static function spendCreatedIp(string $ipHash): bool
    {
        return self::spend(self::createdIpKey($ipHash), self::limit('submit_created_per_ip_per_day'), self::DAY);
    }

    public static function refundCreatedIp(string $ipHash): void
    {
        self::refund(self::createdIpKey($ipHash), self::DAY);
    }

    public static function createdIpRetryAfter(string $ipHash): int
    {
        return RateLimiter::availableIn(self::createdIpKey($ipHash));
    }

    /**
     * A place in the created bookings per phone per day, across all therapists.
     */
    public static function spendCreatedPhone(string $phoneHash): bool
    {
        return self::spend(self::createdPhoneKey($phoneHash), self::limit('submit_per_phone_per_day'), self::DAY);
    }

    public static function refundCreatedPhone(string $phoneHash): void
    {
        self::refund(self::createdPhoneKey($phoneHash), self::DAY);
    }

    public static function createdPhoneRetryAfter(string $phoneHash): int
    {
        return RateLimiter::availableIn(self::createdPhoneKey($phoneHash));
    }

    private static function limit(string $name): int
    {
        return (int) config('booking.'.$name);
    }

    /**
     * Takes one place with an atomic increment. Over the limit, the place is handed straight back, so
     * of N simultaneous callers with one place left exactly one gets true.
     */
    private static function spend(string $key, int $max, int $decaySeconds): bool
    {
        if (RateLimiter::increment($key, $decaySeconds) <= $max) {
            return true;
        }

        self::refund($key, $decaySeconds);

        return false;
    }

    /**
     * Gives one place back, never below zero. The decrement is one atomic step (INCRBY on Redis), with
     * no read before it, so two refunds cannot both act on the same reading. When the counter was
     * already at zero (it expired since the place was taken) the step went below zero, and exactly
     * that one place is added back, again atomically. Concurrent refunds each undo only their own
     * step, so the sum always ends at zero or above. A concurrent spend in that instant sees a count
     * one lower than true, at a count of zero, where it passes anyway.
     */
    private static function refund(string $key, int $decaySeconds): void
    {
        if (RateLimiter::decrement($key, $decaySeconds) < 0) {
            RateLimiter::increment($key, $decaySeconds);
        }
    }
}
