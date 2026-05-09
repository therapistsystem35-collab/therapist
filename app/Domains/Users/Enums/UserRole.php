<?php

declare(strict_types=1);

namespace App\Domains\Users\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Therapist = 'therapist';
    case Patient = 'patient';
}
