<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Enums;

enum TherapistPortalStatus: string
{
    case Active = 'active';
    case NotActivated = 'not_activated';

    public function label(): string
    {
        return $this === self::Active ? 'Active' : 'Not activated';
    }

    public function badgeVariant(): string
    {
        return $this === self::Active ? 'active' : 'disabled';
    }
}
