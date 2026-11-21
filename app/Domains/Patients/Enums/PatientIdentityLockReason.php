<?php

declare(strict_types=1);

namespace App\Domains\Patients\Enums;

/**
 * Which notice the therapist sees when at least one filled identity field is locked.
 */
enum PatientIdentityLockReason: string
{
    case None = 'none';
    case Locked = 'locked';
    case Shared = 'shared';

    public function notice(): ?string
    {
        return match ($this) {
            self::None => null,
            self::Locked => 'Identity is locked. Ask admin to change it.',
            self::Shared => 'This patient is also followed by another practitioner. Ask admin to change identity.',
        };
    }
}
