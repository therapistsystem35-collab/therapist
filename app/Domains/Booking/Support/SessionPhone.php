<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * The phone the patient gave on the details step, bound to one therapist. It passed Turnstile and
 * libphonenumber validation. $otpVerified is true only when it also passed a WhatsApp code
 * (spec 7.4); such a pending request holds capacity, an unverified one does not.
 */
final readonly class SessionPhone
{
    public function __construct(
        public int $therapistId,
        public string $phoneHash,
        public string $e164,
        public bool $otpVerified,
    ) {}
}
