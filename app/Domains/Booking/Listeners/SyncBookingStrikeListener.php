<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Booking\Actions\SyncStrikeForAppointmentAction;
use Throwable;

/**
 * Appointment status changes to strikes (spec 14.2). Does nothing while the feature flag is off. A
 * failure here is reported and never undoes the status change the therapist just made.
 */
final class SyncBookingStrikeListener
{
    public function __construct(private readonly SyncStrikeForAppointmentAction $sync) {}

    public function handle(AppointmentStatusChanged $event): void
    {
        if (! (bool) config('booking.enabled')) {
            return;
        }

        // A therapist's own status change (a no-show they marked) is theirs; everything else is the system's.
        $byTherapist = $event->source === AppointmentStatusSource::Therapist && $event->actorId !== null;

        try {
            $this->sync->execute(
                $event->appointmentId,
                $byTherapist ? AuditActorType::Therapist : AuditActorType::System,
                $byTherapist ? $event->actorId : null,
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
