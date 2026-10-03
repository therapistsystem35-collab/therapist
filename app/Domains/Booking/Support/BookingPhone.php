<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * A phone number accepted at the booking boundary, converted once (spec 7.2
 * step 4.3): E.164 for sending, comparable for every lookup, hash for the
 * booking tables.
 */
final readonly class BookingPhone
{
    public function __construct(
        public string $e164,
        public string $comparable,
        public string $hash,
        public string $regionCode,
    ) {}
}
