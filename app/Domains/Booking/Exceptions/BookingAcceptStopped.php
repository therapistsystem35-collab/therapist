<?php

declare(strict_types=1);

namespace App\Domains\Booking\Exceptions;

use App\Domains\Booking\DTO\AcceptBookingRequestResult;
use RuntimeException;

/**
 * Thrown inside the accept transaction to roll it back, carrying the outcome. A patient file
 * created a moment earlier in the same transaction is rolled back with it.
 */
final class BookingAcceptStopped extends RuntimeException
{
    public function __construct(public readonly AcceptBookingRequestResult $result)
    {
        parent::__construct($result->message);
    }
}
