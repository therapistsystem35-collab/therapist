<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

final class ExerciseApiRequest
{
    /**
     * @param  list<string>  $allowed
     */
    public static function normalizeChoice(string $value, array $allowed): string
    {
        $value = trim($value);

        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    public static function positiveIntOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    public static function datePreset(mixed $value): string
    {
        return self::normalizeChoice((string) $value, ['all', '7d', '30d', '90d', 'custom']);
    }
}
