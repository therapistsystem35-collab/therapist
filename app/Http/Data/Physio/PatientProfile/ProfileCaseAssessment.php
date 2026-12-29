<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\PatientProfile;

/** Whether a case's physical exam is filled in. */
enum ProfileCaseAssessment: string
{
    case Done = 'done';
    case Pending = 'pending';
}
