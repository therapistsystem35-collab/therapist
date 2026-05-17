<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

enum PatientInviteStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Revoked = 'revoked';
}
