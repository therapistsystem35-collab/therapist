<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

enum PatientReportsAccessStatus: string
{
    case NotApplicable = 'not_applicable';
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
}
