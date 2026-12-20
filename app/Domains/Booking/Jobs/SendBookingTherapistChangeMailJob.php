<?php

declare(strict_types=1);

namespace App\Domains\Booking\Jobs;

use App\Domains\Booking\Services\BookingTherapistNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The grouped email about a returning patient's own booking, changes and cancel: one email, with the final state.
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
    ) {}

    public function handle(BookingTherapistNotifier $notifier): void
    {
        // The language is the therapist's, read when the email is built, not when it was queued.
        $notifier->emailFinalChange($this->bookingRequestId, $this->token);
    }
}
