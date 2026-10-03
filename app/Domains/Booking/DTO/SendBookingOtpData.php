<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

final readonly class SendBookingOtpData
{
    public function __construct(
        public int $therapistId,
        public string $phone,
        public string $turnstileToken,
        /** The hidden "website" field. Anything in it means a bot. */
        public ?string $honeypot,
        public ?string $ip,
    ) {}
}
