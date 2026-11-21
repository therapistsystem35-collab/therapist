<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

/**
 * A lead website is kept only when it is an http or https URL with a host. Anything else
 * (javascript:, mailto:, bare text) is dropped, so it can never be rendered as a link.
 */
final class TherapistLeadWebsite
{
    public const int MAX_LENGTH = 500;

    public static function normalize(?string $value): ?string
    {
        $url = trim((string) $value);

        if ($url === '' || mb_strlen($url) > self::MAX_LENGTH || preg_match('/\s/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        return $url;
    }
}
