<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Enums;

enum ActivationTokenStatus: string
{
    case Valid = 'valid';
    case Expired = 'expired';
    case Consumed = 'consumed';
    case Invalid = 'invalid';
}
