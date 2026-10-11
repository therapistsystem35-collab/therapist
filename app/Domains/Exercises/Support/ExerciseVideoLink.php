<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Str;

/**
 * Decides whether an exercise's video value can be printed as a link.
 * Only http and https addresses with a host and a sane length qualify.
 */
final class ExerciseVideoLink
{
    private const int MAX_URL_LENGTH = 500;

    public static function normalize(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH || ! preg_match('#^https?://#i', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $host = is_array($parts) ? Str::lower((string) ($parts['host'] ?? '')) : '';

        return $host === '' ? null : $url;
    }
}
