<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A returning patient was confirmed directly at submit (spec 11.2). The patient gets the confirmation, the therapist an email and an in-app notice.
 * Dispatched after commit (spec 11.1: nothing is sent inside the transaction).
 */
final class BookingConfirmedDirectly
{
    use Dispatchable;

    public function __construct(public readonly int $bookingRequestId) {}
}
