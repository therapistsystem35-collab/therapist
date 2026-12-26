<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

/**
 * Body area / target muscle filter keys for the exercise picker. Values are keyed by lower(trim()),
 * so case variants collapse into one option; NULL / blank becomes UNSPECIFIED.
 */
final class ExercisePickerFilterOptions
{
    public const string UNSPECIFIED = '__none__';

    /**
     * Filter key for a stored value: lower(trim()), or UNSPECIFIED when blank.
     */
    public static function key(?string $value): string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? self::UNSPECIFIED : mb_strtolower($trimmed);
    }
}
