<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Support;

/**
 * Display-only masking. The unmasked IP is always kept in device_fingerprints
 * and audit logs for security/audit purposes — this only affects what the
 * therapist sees in the Devices UI.
 */
final class IpAddressMasker
{
    public static function mask(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        if (str_contains($ip, ':')) {
            return self::maskIpv6($ip);
        }

        return self::maskIpv4($ip);
    }

    /**
     * IPv4: keep the first and last octet, mask the middle two (185.14.22.42 -> 185.xx.xx.42).
     */
    private static function maskIpv4(string $ip): string
    {
        $octets = explode('.', $ip);

        if (count($octets) !== 4) {
            return $ip;
        }

        return sprintf('%s.xx.xx.%s', $octets[0], $octets[3]);
    }

    /**
     * IPv6: keep the first and last group, mask everything in between.
     */
    private static function maskIpv6(string $ip): string
    {
        $groups = explode(':', $ip);

        if (count($groups) < 3) {
            return $ip;
        }

        $first = $groups[0];
        $last = $groups[count($groups) - 1];

        return sprintf('%s:xxxx:xxxx:%s', $first, $last);
    }
}
