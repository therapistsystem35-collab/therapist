<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A patient moved their booked appointment from the manage link. Dispatched after commit.
 */
final class AppointmentChangedByPatient
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $appointmentId,
        public readonly int $therapistId,
    ) {}
}
