<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Events;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An appointment's status was written through AppointmentRepository::updateStatus(), the one place
 * every status change goes through. Dispatched after commit. Lets other domains react (online booking
 * records and removes no-show strikes, spec 14.2) without the Appointments domain importing them.
 */
final class AppointmentStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $appointmentId,
        public readonly int $therapistId,
        public readonly ?AppointmentStatus $from,
        public readonly AppointmentStatus $to,
        // Who set it, as recorded in appointment_status_events: a listener that audits the change names
        // the real actor (a therapist's no-show is theirs, the auto-close is the system's). Null when unknown.
        public readonly ?AppointmentStatusSource $source = null,
        public readonly ?int $actorId = null,
    ) {}
}
