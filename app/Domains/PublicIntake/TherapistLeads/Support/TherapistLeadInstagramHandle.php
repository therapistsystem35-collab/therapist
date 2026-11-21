<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

/**
 * Reduces "@Name", "name", "instagram.com/name" or "https://www.instagram.com/name/?hl=en" to the
 * stored handle: lowercase, no "@", no URL. Returns null when the text is not a profile handle.
 */
final class TherapistLeadInstagramHandle
{
    public const string PATTERN = '/^[a-z0-9._]{1,30}$/';

    /** First path segments that are Instagram pages, not profiles. */
    private const array RESERVED = ['p', 'reel', 'reels', 'explore', 'stories', 'tv', 'accounts', 'direct', 'about', 'developer', 'legal'];

    public static function normalize(?string $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        if (preg_match('~(^|[/.])instagram\.com(/|$)~i', $text) === 1) {
            $text = self::handleFromUrl($text);

            if ($text === null) {
                return null;
            }
        } elseif (str_contains($text, '/') || str_contains($text, ':')) {
            return null;
        }

        $handle = mb_strtolower(ltrim($text, '@'));

        if (preg_match(self::PATTERN, $handle) !== 1 || in_array($handle, self::RESERVED, true)) {
            return null;
        }

        return $handle;
    }

    public static function profileUrl(string $handle): string
    {
        return 'https://www.instagram.com/'.rawurlencode($handle).'/';
    }

    private static function handleFromUrl(string $text): ?string
    {
        $url = preg_match('~^[a-z][a-z0-9+.-]*://~i', $text) === 1 ? $text : 'https://'.$text;
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host !== 'instagram.com' && ! str_ends_with($host, '.instagram.com')) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', (string) ($parts['path'] ?? '')), static fn (string $s): bool => $s !== ''));

        return $segments[0] ?? null;
    }
}
