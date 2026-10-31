<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A pending request has less than booking.expiry_nudge_minutes left and was marked nudged. Dispatched
 * after commit, once per request. The therapist gets an in-app notice.
 */
final class BookingRequestExpiringSoon
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $therapistId,
    ) {}
}
