<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Core\Logging\LogRedactor;

/**
 * Free text the therapist types as a rejection reason: one line, no control characters and no runs
 * of spaces.
 */
final class BookingText
{
    public static function line(?string $text): string
    {
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The same text for the audit trail (spec 21.3). Every email is masked, and so is every phone-like
     * number: 7 or more digits, with spaces, dots or dashes between them or none, with or without a
     * leading +, which keeps only its last 4 digits. A date such as 2026-11-04 or 04.11.2026 is read as a
     * date first and stays as written, so a reason like "Away until 2026-11-10" keeps its meaning.
     */
    public static function masked(string $text): string
    {
        $text = LogRedactor::maskSensitiveSubstrings($text);

        return (string) preg_replace_callback(
            '/(?<date>(?<![\d+])(?:\d{4}([.\-])\d{1,2}\g{-1}\d{1,2}|\d{1,2}([.\-])\d{1,2}\g{-1}\d{4})(?![\d.\-]?\d))|\+?\d(?:[\s.\-]?\d){6,}/u',
            static fn (array $m): string => ($m['date'] ?? '') !== ''
                ? $m[0]
                : '***'.substr((string) preg_replace('/\D+/', '', $m[0]), -4),
            $text,
        );
    }
}
