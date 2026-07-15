<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

/**
 * Builds the stored {@see User::$name_metaphone} value.
 *
 * Primary token is metaphone(first + ' ' + last) per Task 13. The given-name
 * metaphone is appended (space-separated) when it differs so phonetic
 * contractions like "hsen"→"Hussein" (SN vs HSN) can still match.
 */
final class NameMetaphone
{
    public static function fromNames(string $firstName, string $lastName): ?string
    {
        $first = trim($firstName);
        $last = trim($lastName);

        if ($first === '' && $last === '') {
            return null;
        }

        $full = metaphone(trim($first.' '.$last));
        $given = $first !== '' ? metaphone($first) : false;

        $tokens = [];

        if (is_string($full) && $full !== '') {
            $tokens[] = $full;
        }

        if (is_string($given) && $given !== '' && ! in_array($given, $tokens, true)) {
            $tokens[] = $given;
        }

        return $tokens === [] ? null : implode(' ', $tokens);
    }

    /**
     * Metaphone codes derived from a raw search term for phonetic lookup.
     *
     * @return list<string>
     */
    public static function searchCodes(string $term): array
    {
        $trimmed = trim($term);

        if ($trimmed === '') {
            return [];
        }

        $code = metaphone($trimmed);

        return is_string($code) && $code !== '' ? [$code] : [];
    }
}
