<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Enums;

enum ReminderMode: string
{
    case Relative = 'relative';
    case FixedTime = 'fixed_time';

    public function label(): string
    {
        return match ($this) {
            self::Relative => '24 hours before',
            self::FixedTime => 'Fixed daily time',
        };
    }
}
