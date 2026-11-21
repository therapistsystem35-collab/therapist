<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Enums;

/**
 * Columns the lead list can be sorted by. Anything else falls back to the default order
 * (follow-up date first, then newest).
 */
enum TherapistLeadSortColumn: string
{
    case Name = 'name';
    case Followers = 'followers';
    case FoundAt = 'found_at';
    case FollowUpDate = 'follow_up_date';
    case Status = 'status';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $column): string => $column->value,
            self::cases(),
        );
    }
}
