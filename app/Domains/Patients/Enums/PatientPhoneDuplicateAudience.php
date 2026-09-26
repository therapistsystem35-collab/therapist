<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

enum PatientPhoneDuplicateAudience: string
{
    case Physio = 'physio';
    case Admin = 'admin';
}
