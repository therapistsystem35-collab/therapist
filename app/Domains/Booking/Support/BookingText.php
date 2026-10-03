<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * Free text the therapist types that is later sent to a patient (spec 7.2 step 5.7, decision 7).
 * One line, no control characters, no runs of spaces. T8 still runs the value through
 * WhatsAppVariableSanitizer before it reaches a template.
 */
final class BookingText
{
    public static function line(?string $text): string
    {
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', (string) $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
