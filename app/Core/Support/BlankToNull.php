<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * Optional text from a request: an empty or whitespace-only value is null, anything else is trimmed.
 */
final class BlankToNull
{
    /** Scalars are trimmed strings, '' after trimming is null; null, arrays and objects are null. */
    public static function string(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * `$values` with every listed key that holds exactly '' set to null, for merging back into a
     * request before validation. Missing keys stay missing; other values are left as they are.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $keys
     * @return array<array-key, mixed>
     */
    public static function keys(array $values, array $keys): array
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $values) && $values[$key] === '') {
                $values[$key] = null;
            }
        }

        return $values;
    }

    /** A whole number from a validated field, or null when it is null or ''. */
    public static function int(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
