<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;

final class TherapistLeadBulkGuard
{
    public const string MESSAGE_NONE_SELECTED = 'Select at least one lead.';

    public static function maxIds(): int
    {
        return max(1, (int) config('therapist_leads.bulk_max_ids', 1000));
    }

    /**
     * @param  list<int>  $ids
     *
     * @throws InvalidTherapistLeadDataException
     */
    public static function check(array $ids): void
    {
        if ($ids === []) {
            throw new InvalidTherapistLeadDataException(self::MESSAGE_NONE_SELECTED);
        }

        if (count($ids) > self::maxIds()) {
            throw new InvalidTherapistLeadDataException(sprintf('Select at most %d leads at a time.', self::maxIds()));
        }
    }
}
