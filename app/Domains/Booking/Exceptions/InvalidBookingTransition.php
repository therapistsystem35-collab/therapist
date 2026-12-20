<?php

declare(strict_types=1);

namespace App\Domains\Booking\Exceptions;

use App\Domains\Booking\Enums\BookingRequestStatus;
use LogicException;

/**
 * A booking request was asked to move to a status the state machine does not allow (final statuses never move).
 */
final class InvalidBookingTransition extends LogicException
{
    public static function between(BookingRequestStatus $from, BookingRequestStatus $to): self
    {
        return new self("A booking request cannot go from {$from->value} to {$to->value}.");
    }
}
