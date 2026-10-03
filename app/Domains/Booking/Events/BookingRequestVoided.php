<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A pending request was closed by the system because the therapist's subscription locked out (spec 18).
 * Dispatched after commit, once per request.
 */
final class BookingRequestVoided
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $therapistId,
    ) {}
}
