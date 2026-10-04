<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;

/**
 * The one place that turns a booking event into messages (spec 12, 17). Called from the listeners in
 * BookingNotificationSubscriber, which run after commit. Patient messages are queued jobs (retries,
 * failed_jobs). The therapist's in-app notice and email are written here, right away, because they
 * are cheap and must not depend on a worker being up.
 *
 *   request created        patient: received. therapist: in-app, email if on.
 *   confirmed directly     patient: confirmation (reminder window rule). therapist: in-app, email if on.
 *   accepted by therapist  patient: confirmation (reminder window rule).
 *   rejected               patient: rejected with the reason.
 *   expired, voided        patient: rejected with the fixed system reason.
 *   appointment cancelled  therapist: in-app, email if on.
 *   request cancelled      therapist: in-app only.
 *   link paused (30 live)  therapist: in-app, at most once every 6 hours.
 */
final class BookingNotificationService
{
    public function __construct(private readonly BookingTherapistNotifier $therapist) {}

    public function requestCreated(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::RECEIVED, $requestId);
        $this->therapist->requestReceived($requestId);
    }

    public function confirmedDirectly(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::CONFIRMED, $requestId);
        $this->therapist->bookedDirectly($requestId);
    }

    public function accepted(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::CONFIRMED, $requestId);
    }

    public function rejected(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::REJECTED, $requestId);
    }

    public function expired(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::REJECTED, $requestId, BookingPatientMessageService::REASON_EXPIRED);
    }

    public function voided(int $requestId): void
    {
        SendBookingPatientMessageJob::dispatch(BookingPatientMessageService::REJECTED, $requestId, BookingPatientMessageService::REASON_VOID);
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
