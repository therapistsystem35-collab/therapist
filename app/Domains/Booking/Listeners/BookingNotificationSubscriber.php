<?php

declare(strict_types=1);

namespace App\Domains\Booking\Listeners;

use App\Domains\Booking\Events\AppointmentCancelledByPatient;
use App\Domains\Booking\Events\BookingConfirmedDirectly;
use App\Domains\Booking\Events\BookingLinkPaused;
use App\Domains\Booking\Events\BookingRequestAccepted;
use App\Domains\Booking\Events\BookingRequestCancelledByPatient;
use App\Domains\Booking\Events\BookingRequestCreated;
use App\Domains\Booking\Events\BookingRequestExpired;
use App\Domains\Booking\Events\BookingRequestRejected;
use App\Domains\Booking\Events\BookingRequestVoided;
use App\Domains\Booking\Services\BookingNotificationService;
use Closure;
use Illuminate\Events\Dispatcher;
use Throwable;

/**
 * Every booking event to its messages. The events are dispatched after commit by the Actions, so
 * nothing here runs for a transaction that rolled back (spec 11.1). While the feature flag is off no
 * request exists, so none of this runs.
 */
final class BookingNotificationSubscriber
{
    public function __construct(private readonly BookingNotificationService $notifications) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(BookingRequestCreated::class, fn (BookingRequestCreated $e) => $this->safely(fn () => $this->notifications->requestCreated($e->bookingRequestId)));
        $events->listen(BookingConfirmedDirectly::class, fn (BookingConfirmedDirectly $e) => $this->safely(fn () => $this->notifications->confirmedDirectly($e->bookingRequestId)));
        $events->listen(BookingRequestAccepted::class, fn (BookingRequestAccepted $e) => $this->safely(fn () => $this->notifications->accepted($e->bookingRequestId)));
        $events->listen(BookingRequestRejected::class, fn (BookingRequestRejected $e) => $this->safely(fn () => $this->notifications->rejected($e->bookingRequestId)));
        $events->listen(BookingLinkPaused::class, fn (BookingLinkPaused $e) => $this->safely(fn () => $this->notifications->linkPaused($e->therapistId)));
        $events->listen(BookingRequestExpired::class, fn (BookingRequestExpired $e) => $this->safely(fn () => $this->notifications->expired($e->bookingRequestId)));
        $events->listen(BookingRequestVoided::class, fn (BookingRequestVoided $e) => $this->safely(fn () => $this->notifications->voided($e->bookingRequestId)));
        $events->listen(AppointmentCancelledByPatient::class, fn (AppointmentCancelledByPatient $e) => $this->safely(fn () => $this->notifications->appointmentCancelledByPatient($e->bookingRequestId)));
        $events->listen(BookingRequestCancelledByPatient::class, fn (BookingRequestCancelledByPatient $e) => $this->safely(fn () => $this->notifications->requestCancelledByPatient($e->bookingRequestId)));
    }

    /**
     * A message that cannot be sent must never undo or break a booking (edges 29 and 30). The failure is
     * reported to system errors, and the queued jobs keep their own retries and failed_jobs record.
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
