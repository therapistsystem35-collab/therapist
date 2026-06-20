<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

final class PortalPasswordGenerator
{
    /**
     * Unambiguous characters only — removes: 0, O, I, l, 1.
     *
     * Alphabet breakdown:
     *   Uppercase A–Z minus I, O  → 24 chars
     *   Lowercase a–z minus i, l, o → 23 chars
     *   Digits 2–9                → 8 chars
     *   Total                     → 55 chars
     *
     * Entropy: log2(55^12) ≈ 69.4 bits — well above the 64-bit minimum.
     */
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    /** Number of characters per group. */
    private const int GROUP_SIZE = 4;

    /** Number of groups. */
    private const int GROUPS = 3;

    /**
     * Generate a cryptographically random, human-typeable portal password.
     *
     * Format: `XXXX-XXXX-XXXX` (14 characters total).
     * Uses rejection sampling to eliminate modulo bias.
     */
    public static function generate(): string
    {
        $alphabet = self::ALPHABET;
        $len = strlen($alphabet);

        // Largest multiple of $len that fits in a byte — rejection threshold.
        $threshold = (int) floor(256 / $len) * $len;

        $chars = '';
        $needed = self::GROUP_SIZE * self::GROUPS;

        while (strlen($chars) < $needed) {
            $byte = ord(random_bytes(1));
            // Discard bytes at or above $threshold to eliminate modulo bias.
            if ($byte < $threshold) {
                $chars .= $alphabet[$byte % $len];
            }
        }

        return implode('-', str_split($chars, self::GROUP_SIZE));
    }
}
