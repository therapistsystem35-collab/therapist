<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The therapist moved an appointment to another patient (or to or from a guest name) through
 * AppointmentService::update(). Dispatched after commit. Lets other domains follow the appointment's
 * current patient (online booking moves its limits, strikes and manage link with it) without the
 * Appointments domain importing them. Null ids are a guest booking.
 */
final readonly class AppointmentPatientChanged
{
    use Dispatchable;

    public function __construct(
        public int $appointmentId,
        public int $therapistId,
        public ?int $fromPatientId,
        public ?int $toPatientId,
    ) {}
}
