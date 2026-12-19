<?php

declare(strict_types=1);

namespace App\Domains\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The patient answered a proposed time, or let it run out. Dispatched after commit.
 */
final class BookingTimeProposalClosed
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingRequestId,
        /** A final BookingRequestStatus value: accepted, declined or expired, or `not_sent` when the time was taken before its message went out. */
        public readonly string $outcome,
    ) {}
}
