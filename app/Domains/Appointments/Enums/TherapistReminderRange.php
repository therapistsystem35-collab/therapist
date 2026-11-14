<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Enums;

use Carbon\CarbonImmutable;

/**
 * How far back the Past tab of the therapist Reminders page looks, by appointment start. Keeps
 * the default list (and its counts) small; All lifts the limit. A row with no appointment date
 * snapshot cannot be placed in a range, so it shows under All only.
 */
enum TherapistReminderRange: string
{
    case Week = '7';
    case Month = '30';
    case All = 'all';

    public const DEFAULT = self::Week;

    public function label(): string
    {
        return match ($this) {
            self::Week => 'Last 7 days',
            self::Month => 'Last 30 days',
            self::All => 'All',
        };
    }

    /** Days back from now, or null for no limit. */
    public function days(): ?int
    {
        return match ($this) {
            self::Week => 7,
            self::Month => 30,
            self::All => null,
        };
    }

    /** The earliest appointment start this range keeps (in $now's zone), or null for All. */
    public function since(CarbonImmutable $now): ?CarbonImmutable
    {
        $days = $this->days();

        return $days !== null ? $now->subDays($days) : null;
    }

    /** A known value, else the default. */
    public static function fromInput(string $value): self
    {
        return self::tryFrom($value) ?? self::DEFAULT;
    }
}
