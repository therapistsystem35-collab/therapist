<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Enums;

enum ReminderMode: string
{
    case Relative = 'relative';
    case FixedTime = 'fixed_time';
}
