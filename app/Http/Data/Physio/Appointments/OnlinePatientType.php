<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

/** Whether an online booking was made as a new or a returning patient. */
enum OnlinePatientType: string
{
    case New = 'new';
    case Returning = 'returning';
}
