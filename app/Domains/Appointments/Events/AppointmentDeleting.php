<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Events;

use App\Domains\Appointments\Enums\AppointmentStatusSource;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An appointment is about to be hard deleted through AppointmentRepository::delete(), the one delete path.
 *
 * Unlike the other Appointments events this one is dispatched inside the delete transaction, after the row
 * lock and before the row goes, so a domain whose rows the delete cascades away can read and record them
 * first (online booking audits the no-show strike it loses, spec 21) without the Appointments domain
 * importing it. Listeners run in that transaction: they must be synchronous, touch only the database, and
 * never throw (a failure is theirs to catch, the delete goes on).
 */
final readonly class AppointmentDeleting
{
    use Dispatchable;

    public function __construct(
        public int $appointmentId,
        public int $therapistId,
        public AppointmentStatusSource $source,
        public ?int $actorId,
    ) {}
}
