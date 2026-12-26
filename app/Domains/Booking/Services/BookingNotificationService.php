<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

/**
 * The one place that turns a booking event into notices (spec 12, 17). Called from the listeners in
 * BookingNotificationSubscriber, which run after commit. These are the therapist's notices: in-app
 * always and an email when notify_email is on. The patient's WhatsApp messages are BookingPatientMessages.
 *
 *   request created        therapist: in-app, email if on.
 *   confirmed directly     therapist: in-app, email if on.
 *   appointment cancelled  therapist: in-app, email if on.
 *   request cancelled      therapist: in-app only.
 *   link paused (30 live)  therapist: in-app, at most once every 6 hours.
 *   request expiring soon  therapist: in-app, once per request (booking.expiry_nudge_*).
 *   request expired        therapist: in-app, when booking.notify_expired is on.
 *   confirmation failed    therapist: in-app, when booking_confirmed did not reach a new patient.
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

    public function appointmentChangedByPatient(int $requestId): void
    {
        $this->therapist->appointmentChangedByPatient($requestId);
    }

    public function requestCancelledByPatient(int $requestId): void
    {
        $this->therapist->requestCancelledByPatient($requestId);
    }

    public function requestExpiringSoon(int $requestId): void
    {
        $this->therapist->requestExpiringSoon($requestId);
    }

    public function requestExpired(int $requestId): void
    {
        $this->therapist->requestExpired($requestId);
    }

    public function proposalAccepted(int $requestId): void
    {
        $this->therapist->proposalAccepted($requestId);
    }

    public function proposalDeclined(int $requestId): void
    {
        $this->therapist->proposalDeclined($requestId);
    }

    public function proposalExpired(int $requestId): void
    {
        $this->therapist->proposalExpired($requestId);
    }

    public function proposalNotSent(int $requestId): void
    {
        $this->therapist->proposalNotSent($requestId);
    }

    public function confirmationNotDelivered(int $requestId): void
    {
        $this->therapist->confirmationNotDelivered($requestId);
    }
}
