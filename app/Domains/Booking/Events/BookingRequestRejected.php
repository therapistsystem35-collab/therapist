<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The therapist rejected a pending request. The patient gets the rejection with the reason.
 * Dispatched after commit (spec 11.1: nothing is sent inside the transaction).
 */
final class BookingRequestRejected
{
    use Dispatchable;

    public function __construct(public readonly int $bookingRequestId) {}
}
