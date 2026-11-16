<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\Exceptions\InvalidTherapistLeadDataException;

final class TherapistLeadDate
{
    public const string MESSAGE_INVALID = 'Follow-up date must be a valid date.';

    /**
     * A Y-m-d date, or null for blank input.
     *
     * @throws InvalidTherapistLeadDataException
     */
    public static function parseOrFail(?string $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        if ($date === false || $date->format('Y-m-d') !== $text) {
            throw new InvalidTherapistLeadDataException(self::MESSAGE_INVALID);
        }

        return $text;
    }
}
