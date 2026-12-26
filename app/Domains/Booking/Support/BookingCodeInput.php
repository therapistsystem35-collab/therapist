<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Patients\Support\PatientBookingCode;

/**
 * What a returning patient typed in the booking code field, in the stored form (HUS-90): upper case, Arabic
 * digits as 0 to 9, spaces and dashes dropped (a code read out or copied in groups still matches).
 */
final class BookingCodeInput
{
    /** The longest raw input looked at, spaces and dashes included. */
    public const int MAX_TYPED = 100;

    /**
     * The stored form, or '' when the input is empty or too long to be a code. Any other input is compared
     * as is: a wrong code is a miss like any other, never a separate answer.
     */
    public static function normalize(string $typed): string
    {
        if (mb_strlen($typed) > self::MAX_TYPED) {
            return '';
        }

        $code = mb_strtoupper((string) preg_replace('/[\s\-‐-―]+/u', '', BookingDigits::toAscii($typed)));

        return mb_strlen($code) > PatientBookingCode::MAX_LENGTH ? '' : $code;
    }
}
