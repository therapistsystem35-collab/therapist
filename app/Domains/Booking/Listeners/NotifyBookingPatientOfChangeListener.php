<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Events\AppointmentDeleting;
use App\Domains\Appointments\Events\AppointmentRescheduled;
use App\Domains\Appointments\Events\AppointmentStatusChanged;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Services\BookingChangeNotices;
use Closure;
use Illuminate\Events\Dispatcher;
use Throwable;

/**
 * A therapist moves, cancels, restores or deletes an appointment that was booked online. A patient's own
 * change or cancel is not the therapist's and is handled where it happens.
 */
final class NotifyBookingPatientOfChangeListener
{
    public function __construct(
        private readonly BookingChangeNotices $notices,
        private readonly AppointmentClock $clock,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(AppointmentRescheduled::class, [self::class, 'rescheduled']);
        $events->listen(AppointmentStatusChanged::class, [self::class, 'statusChanged']);
        $events->listen(AppointmentDeleting::class, [self::class, 'deleting']);
    }

    public function rescheduled(AppointmentRescheduled $event): void
    {
        $this->safely(fn () => $this->notices->changedByTherapist($event->appointmentId));
    }

    public function statusChanged(AppointmentStatusChanged $event): void
    {
        // Scheduled again is a restore: it undoes a cancel that has not been sent yet.
        if ($event->source === AppointmentStatusSource::Therapist
            && ($event->to === AppointmentStatus::Cancelled || $event->to === AppointmentStatus::Scheduled)) {
            $this->safely(fn () => $this->notices->changedByTherapist($event->appointmentId));
        }
    }

    public function deleting(AppointmentDeleting $event): void
    {
        $this->safely(function () use ($event): void {
            $appointment = AppointmentSchedule::query()->find($event->appointmentId);

            // Deleting history (a past or already cancelled row) is record keeping, not news.
            if ($appointment !== null && $appointment->status === AppointmentStatus::Scheduled && ! $this->clock->startAt($appointment)->isPast()) {
                $this->notices->changedByTherapist($event->appointmentId, deleting: true);
            }
        });
    }

    private function safely(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
