<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Free text the therapist types (a reject reason, a blocklist note): one line, no control characters,
 * no runs of spaces.
 */
final class BookingText
{
    public static function line(?string $text): string
    {
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
