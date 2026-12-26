<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Events\AppointmentDeleting;
use App\Domains\Booking\Actions\RemoveStrikeForDeletedAppointmentAction;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * An appointment is about to be hard deleted: its no-show strike is removed and audited first, inside the
 * delete transaction (AppointmentDeleting). Runs whether or not the feature flag is on, because the delete
 * removes the strike either way and the audit must say so.
 *
 * Its own savepoint: a failure here rolls back only this work, is reported, and never stops the delete the
 * therapist asked for (the cascade still removes the strike).
 */
final class RemoveBookingStrikeOnDeleteListener
{
    public function __construct(private readonly RemoveStrikeForDeletedAppointmentAction $remove) {}

    public function handle(AppointmentDeleting $event): void
    {
        $byTherapist = $event->source === AppointmentStatusSource::Therapist && $event->actorId !== null;

        try {
            DB::transaction(fn () => $this->remove->execute(
                $event->appointmentId,
                $byTherapist ? AuditActorType::Therapist : AuditActorType::System,
                $byTherapist ? $event->actorId : null,
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
