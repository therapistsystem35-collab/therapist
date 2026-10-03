<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A pending request ran out of time (spec 9.3). Dispatched after commit, once per request, so the
 * patient message (T8, "The clinic couldn't confirm in time") is sent exactly once.
 */
final class BookingRequestExpired
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $therapistId,
    ) {}
}
