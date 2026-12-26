<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

/** How a booking attempt went: the colour of the inline outcome. */
enum BookingOutcomeStatus: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Error = 'error';
}
