<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * The booking code of a patient account (HUS-90): what a returning patient types on the public booking page
 * with the phone. One per account (users row), shared by all of the patient's therapists, random, never
 * derived from the file number. Stored as a keyed hash plus an encrypted copy (AccountBookingCodeService). The alphabet leaves
 * out characters that are easy to misread or mistype: 0/O, 1/I/L, 2/Z, 5/S, 8/B.
 */
final class PatientBookingCode
{
    public const string ALPHABET = '34679ACDEFGHJKMNPQRTUVWXY';

    /** The floor for config('booking.patient_code_length'): shorter codes are too easy to guess. */
    public const int MIN_LENGTH = 6;

    /** Column width. Codes of an older, longer setting still fit. */
    public const int MAX_LENGTH = 32;

    /** The length of new codes: the configured value, never below MIN_LENGTH or above MAX_LENGTH. */
    public static function length(): int
    {
        return min(self::MAX_LENGTH, max(self::MIN_LENGTH, (int) config('booking.patient_code_length', 8)));
    }
}
