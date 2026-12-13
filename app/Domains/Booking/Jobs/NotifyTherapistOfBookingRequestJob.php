<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Services\BookingNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * The therapist's in-app notice and email for a new pending request (spec 12.1), off the patient's request.
 *
 * Queued so the "Request sent" answer costs the same whether a request was created or not: a submit that
 * must look sent but created nothing (a duplicate or a limit on an unproven phone, spec 15.4 item 1) does
 * no notice work, and a real one now does none in the response either. The page language of the submit is
 * carried along, so the notice reads as it did when it was written in the request. The same job carries the
 * other notices about what a patient did. A notice that fails is tried again, then reported; it never breaks
 * a booking (edge 30), and the queued email keeps its own retries.
 */
final class NotifyTherapistOfBookingRequestJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly string $locale,
        /** The notice, as a BookingNotificationService method. */
        public readonly string $notice = 'requestCreated',
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(BookingNotificationService $notifications): void
    {
        $previous = app()->getLocale();
        app()->setLocale($this->locale);

        try {
            $notifications->{$this->notice}($this->bookingRequestId);
        } finally {
            app()->setLocale($previous);
        }
    }

    public function failed(Throwable $failure): void
    {
        report($failure);
    }
}
