<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Events\AppointmentChangedByPatient;
use App\Domains\Booking\Events\BookingConfirmedDirectly;
use App\Domains\Booking\Events\BookingLinkPaused;
use App\Domains\Booking\Events\BookingRequestCancelledByPatient;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Events\BookingRequestExpired;
use App\Domains\Booking\Events\BookingRequestExpiringSoon;
use App\Domains\Booking\Events\BookingTimeProposalClosed;
use App\Domains\Booking\Jobs\NotifyTherapistOfBookingRequestJob;
use App\Domains\Booking\Services\BookingChangeNotices;
use App\Domains\Booking\Services\BookingNotificationService;
use Closure;
use Illuminate\Events\Dispatcher;
use Throwable;

/**
 * Every booking event to the therapist's notices. The events are dispatched after commit by the
 * Actions, so nothing here runs for a transaction that rolled back (spec 11.1). While the feature flag
 * is off no request exists, so none of this runs.
 */
final class BookingNotificationSubscriber
{
    public function __construct(
        private readonly BookingNotificationService $notifications,
        private readonly BookingChangeNotices $changes,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        // On the queue: the "Request sent" answer then costs the same whether a request was created or not.
        $events->listen(BookingRequestCreated::class, fn (BookingRequestCreated $e) => $this->safely(fn () => NotifyTherapistOfBookingRequestJob::dispatch($e->bookingRequestId)));
        $events->listen(BookingConfirmedDirectly::class, fn (BookingConfirmedDirectly $e) => $this->safely(fn () => $this->notice($e->bookingRequestId, 'confirmedDirectly')));
        // The therapist's email for a returning patient's booking joins the same per-patient batch as its changes.
        $events->listen(BookingConfirmedDirectly::class, fn (BookingConfirmedDirectly $e) => $this->safely(fn () => $this->changes->bookedByPatient($e->bookingRequestId)));
        $events->listen(BookingLinkPaused::class, fn (BookingLinkPaused $e) => $this->safely(fn () => $this->notifications->linkPaused($e->therapistId)));
        $events->listen(AppointmentCancelledByPatient::class, fn (AppointmentCancelledByPatient $e) => $this->safely(fn () => $this->notice($e->bookingRequestId, 'appointmentCancelledByPatient')));
        $events->listen(AppointmentChangedByPatient::class, fn (AppointmentChangedByPatient $e) => $this->safely(fn () => $this->notice($e->bookingRequestId, 'appointmentChangedByPatient')));
        $events->listen(BookingRequestCancelledByPatient::class, fn (BookingRequestCancelledByPatient $e) => $this->safely(fn () => $this->notice($e->bookingRequestId, 'requestCancelledByPatient')));
        $events->listen(BookingRequestExpiringSoon::class, fn (BookingRequestExpiringSoon $e) => $this->safely(fn () => $this->notifications->requestExpiringSoon($e->bookingRequestId)));
        $events->listen(BookingRequestExpired::class, fn (BookingRequestExpired $e) => $this->safely(fn () => $this->notifications->requestExpired($e->bookingRequestId)));
        $events->listen(BookingTimeProposalClosed::class, fn (BookingTimeProposalClosed $e) => $this->safely(fn () => $this->notice($e->bookingRequestId, match ($e->outcome) {
            'accepted' => 'proposalAccepted',
            'declined' => 'proposalDeclined',
            'not_sent' => 'proposalNotSent',
            default => 'proposalExpired',
        })));
        // The patient changed or cancelled: they know. The therapist's email is grouped; in-app is above.
        $events->listen(AppointmentCancelledByPatient::class, fn (AppointmentCancelledByPatient $e) => $this->safely(fn () => $this->changes->changedByPatient($e->bookingRequestId)));
        $events->listen(AppointmentChangedByPatient::class, fn (AppointmentChangedByPatient $e) => $this->safely(fn () => $this->changes->changedByPatient($e->bookingRequestId)));
    }

    private function notice(int $bookingRequestId, string $notice): void
    {
        NotifyTherapistOfBookingRequestJob::dispatch($bookingRequestId, $notice);
    }

    /**
     * A notice that cannot be sent must never undo or break a booking (edge 30). The failure is
     * reported to system errors, and the queued emails keep their own retries and failed_jobs record.
     */
    private function safely(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
