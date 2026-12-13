<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Services\BookingTherapistNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The grouped email about a patient's own changes and cancel: one email, with the final state.
 */
final class SendBookingTherapistChangeMailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly int $bookingRequestId,
        public readonly string $token,
        public readonly string $locale,
    ) {}

    public function handle(BookingTherapistNotifier $notifier): void
    {
        $previous = app()->getLocale();
        app()->setLocale($this->locale);

        try {
            $notifier->emailFinalChange($this->bookingRequestId, $this->token);
        } finally {
            app()->setLocale($previous);
        }
    }
}
