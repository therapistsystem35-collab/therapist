<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

/** A calendar search hit is a patient file, or the name of a guest booked without one. */
enum CalendarSearchKind: string
{
    case Patient = 'patient';
    case Guest = 'guest';
}
