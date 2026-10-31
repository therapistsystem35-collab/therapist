<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A patient cancelled a pending request from the manage link (spec 12.1: in-app notice only, no email).
 */
final class BookingRequestCancelledByPatient
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $therapistId,
    ) {}
}
