<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * How a therapist handles incoming requests (spec 5.1).
 *
 * `AutoReturning` applies only when the patient matched an existing record of
 * this therapist and has zero strikes (spec 11.2.2); everything else falls back
 * to manual review.
 */
enum ApprovalMode: string
{
    case Manual = 'manual';
    case AutoReturning = 'auto_returning';
    case AutoAll = 'auto_all';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual for all',
            self::AutoReturning => 'Auto accept returning',
            self::AutoAll => 'Auto accept all',
        };
    }

    /**
     * Whether this mode can auto-accept at all. Returning-only still has to check
     * the match and strike conditions at accept time.
     */
    public function allowsAutoAccept(): bool
    {
        return $this !== self::Manual;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
