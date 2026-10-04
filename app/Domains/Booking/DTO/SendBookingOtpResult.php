<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Support\BookingRateLimits;

/**
 * What BookingOtpService::issue() answers. `sent` is returned for every path that
 * gets past the checks, including a filled honeypot, and never depends on
 * whether the phone belongs to an existing patient (spec 15.4.1).
 */
final readonly class SendBookingOtpResult
{
    public const string SENT = 'sent';

    public const string BLOCKED = 'blocked';

    public const string RATE_LIMITED = 'rate_limited';

    public const string INVALID_PHONE = 'invalid_phone';

    public const string TURNSTILE_FAILED = 'turnstile_failed';

    public const string UNAVAILABLE = 'unavailable';

    public function __construct(
        public string $status,
        /** Seconds before the patient may ask again (cooldown on success, the wait when limited). */
        public int $retryAfterSeconds = 0,
        /** InvalidBookingPhoneException reason when the phone was refused. */
        public ?string $phoneError = null,
    ) {}

    public static function sent(): self
    {
        return new self(self::SENT, BookingRateLimits::cooldownSeconds());
    }

    public function isSent(): bool
    {
        return $this->status === self::SENT;
    }
}
