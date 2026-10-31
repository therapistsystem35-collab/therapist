<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A submit was refused because 30 or more requests are waiting on the link (spec 15.2, edge 33).
 * Dispatched after commit. The therapist is told once in a while, not once per refused submit.
 */
final class BookingLinkPaused
{
    use Dispatchable;

    public function __construct(public readonly int $therapistId) {}
}
