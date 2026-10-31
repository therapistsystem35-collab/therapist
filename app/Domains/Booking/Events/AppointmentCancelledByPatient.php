<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A patient cancelled a confirmed online appointment from the manage link (spec 12.1, 13.5.2).
 * Dispatched after commit. The therapist email and in-app notice (T8) listen to it.
 */
final class AppointmentCancelledByPatient
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly int $appointmentId,
        public readonly int $therapistId,
    ) {}
}
