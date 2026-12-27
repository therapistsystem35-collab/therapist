<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Patients;

/** What the add-patient lookup found: matches, too many to list, or nobody. */
enum PatientSearchState: string
{
    case Results = 'results';
    case TooMany = 'toomany';
    case NotFound = 'notfound';
}
