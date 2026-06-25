<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Enums;

enum QuotaLimitType: string
{
    case Patients = 'patients';
    case Storage = 'storage';

    public function label(): string
    {
        return match ($this) {
            self::Patients => 'Patients',
            self::Storage => 'Storage',
        };
    }
}
