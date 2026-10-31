<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Core\Audit\Enums\AuditActorType;
use App\Domains\Appointments\Events\AppointmentPatientChanged;
use App\Domains\Booking\Actions\SyncBookingHolderAction;
use App\Domains\Booking\Actions\SyncStrikeForAppointmentAction;
use Throwable;

/**
 * An appointment moved to another patient: the booking limits, the manage link and an existing strike
 * follow it. The holder is kept even while the feature flag is off, so the requester's link is right the
 * day booking opens again; the strike follows the same rule as SyncBookingStrikeListener. A failure here
 * is reported and never undoes the edit the therapist just saved.
 */
final class SyncBookingHolderListener
{
    public function __construct(
        private readonly SyncBookingHolderAction $holder,
        private readonly SyncStrikeForAppointmentAction $strikes,
    ) {}

    public function handle(AppointmentPatientChanged $event): void
    {
        try {
            $changed = $this->holder->execute($event->appointmentId, $event->fromPatientId);

            if ($changed && (bool) config('booking.enabled')) {
                // Only the therapist moves an appointment to another patient (AppointmentService::update()).
                $this->strikes->execute($event->appointmentId, AuditActorType::Therapist, $event->therapistId);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
