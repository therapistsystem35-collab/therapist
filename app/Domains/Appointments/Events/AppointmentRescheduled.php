<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A still scheduled appointment moved to another day, time or place. Dispatched after commit.
 */
final class AppointmentRescheduled
{
    use Dispatchable;

    public function __construct(
        public readonly int $appointmentId,
        public readonly int $therapistId,
    ) {}
}
