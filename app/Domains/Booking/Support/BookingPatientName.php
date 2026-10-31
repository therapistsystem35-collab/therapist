<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * A new patient's full name (spec 7.2 step 4, new path item 3): 2 to 100 letters, spaces, Arabic
 * allowed, and the marks real names use (apostrophe, dot, hyphen). Runs of spaces collapse to one.
 */
final class BookingPatientName
{
    private const int MIN_LENGTH = 2;

    private const int MAX_LENGTH = 100;

    /**
     * The cleaned name, or null when it does not qualify.
     */
    public static function clean(?string $input): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $input));
        $length = mb_strlen($name);

        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH || preg_match('/^[\p{L}\p{M}][\p{L}\p{M} \'.\-]*$/u', $name) !== 1) {
            return null;
        }

        return $name;
    }
}
