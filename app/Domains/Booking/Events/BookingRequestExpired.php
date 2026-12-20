<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A pending request closed unanswered (BookingRequestExpiry, whichever path met it first). Dispatched after
 * commit. The therapist gets an in-app notice when booking.notify_expired is on; the patient nothing.
 */
final class BookingRequestExpired
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $therapistId,
    ) {}
}
