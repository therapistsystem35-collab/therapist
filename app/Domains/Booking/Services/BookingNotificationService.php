<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

/**
 * The one place that turns a booking event into notices (spec 12, 17). Called from the listeners in
 * BookingNotificationSubscriber, which run after commit. Only the therapist hears anything: an in-app
 * notice always and an email when notify_email is on. TheraLink sends the patient nothing about a
 * booking; the done screen and the manage link show the status.
 *
 *   request created        therapist: in-app, email if on.
 *   confirmed directly     therapist: in-app, email if on.
 *   appointment cancelled  therapist: in-app, email if on.
 *   request cancelled      therapist: in-app only.
 *   link paused (30 live)  therapist: in-app, at most once every 6 hours.
 */
final class BookingNotificationService
{
    public function __construct(private readonly BookingTherapistNotifier $therapist) {}

    public function requestCreated(int $requestId): void
    {
        $this->therapist->requestReceived($requestId);
    }

    public function confirmedDirectly(int $requestId): void
    {
        $this->therapist->bookedDirectly($requestId);
    }

    public function linkPaused(int $therapistId): void
    {
        $this->therapist->linkPaused($therapistId);
    }

    public function appointmentCancelledByPatient(int $requestId): void
    {
        $this->therapist->appointmentCancelledByPatient($requestId);
    }

    public function requestCancelledByPatient(int $requestId): void
    {
        $this->therapist->requestCancelledByPatient($requestId);
    }
}
