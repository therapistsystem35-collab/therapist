<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new patient request was saved (pending). The patient gets the received message, the therapist an email and an in-app notice.
 * Dispatched after commit (spec 11.1: nothing is sent inside the transaction).
 */
final class BookingRequestCreated
{
    use Dispatchable;

    public function __construct(public readonly int $bookingRequestId) {}
}
