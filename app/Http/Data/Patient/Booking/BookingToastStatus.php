<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

enum BookingToastStatus: string
{
    case Success = 'success';
    case Warning = 'warning';
}
