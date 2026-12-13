<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

/**
 * What a typed file number may mean (spec 7.2 step 4 item 1, decision 22). Trimmed and compared in
 * upper case. The P- prefix of generated numbers is optional, so 42, 0042, P42 and p-0042 all mean
 * P-0042. A number the therapist typed in another shape is matched as typed.
 */
final class BookingFileNumber
{
    public const int MAX_LENGTH = 100;

    /** Width of generated numbers (PatientFileNoRepository). */
    private const int GENERATED_DIGITS = 4;

    /**
     * Upper case forms to compare against upper(patients.file_no). Empty when the input is unusable.
     *
     * @return list<string>
     */
    public static function forms(string $input): array
    {
        $typed = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', BookingDigits::toAscii($input))));

        if ($typed === '' || mb_strlen($typed) > self::MAX_LENGTH) {
            return [];
        }

        $forms = [$typed];

        if (preg_match('/^(?:P\s*-?\s*)?0*(\d{1,9})$/', $typed, $m) === 1) {
            $forms[] = 'P-'.str_pad($m[1], self::GENERATED_DIGITS, '0', STR_PAD_LEFT);
        }

        return array_values(array_unique($forms));
    }
}
