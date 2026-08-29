<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

final class PhoneE164Normalizer
{
    public function format(?string $phone): ?string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->digits($trimmed);

        if ($digits === '') {
            return $trimmed;
        }

        if (str_starts_with($trimmed, '+')) {
            return $this->normalizeInternationalDigits($digits);
        }

        if ($this->isInternationalDigits($digits)) {
            return $this->normalizeInternationalDigits($digits);
        }

        if (strlen($digits) === 7) {
            return '0'.$digits;
        }

        if (strlen($digits) === 8) {
            return $digits;
        }

        return $trimmed;
    }

    /**
     * Normalize to E.164 or return null when the value is blank / incomplete
     * only when nothing phone-like was entered.
     */
    public function formatOrBlank(?string $phone): ?string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->digits($trimmed);

        if (str_starts_with($trimmed, '+') && ($digits === '' || $digits === PhoneNumberRules::LEBANON_DIAL)) {
            return null;
        }

        if ($digits === '') {
            return $trimmed;
        }

        return $this->format($trimmed);
    }

    public function comparable(?string $phone): string
    {
        $formatted = $this->formatOrBlank($phone);

        if ($formatted === null) {
            return '';
        }

        $trimmed = trim($formatted);
        $digits = $this->digits($trimmed);

        if (str_starts_with($trimmed, '+')) {
            if (PhoneNumberRules::isLebanonE164($trimmed)) {
                $local = PhoneNumberRules::localDigitsAfterDial($trimmed, PhoneNumberRules::LEBANON_DIAL);

                if ($local === '') {
                    return '';
                }

                return strlen($local) === 7 ? '0'.$local : $local;
            }

            return '+'.$digits;
        }

        return $digits;
    }

    public function digits(?string $phone): string
    {
        return (string) preg_replace('/\D+/', '', trim((string) ($phone ?? '')));
    }

    private function isInternationalDigits(string $digits): bool
    {
        return str_starts_with($digits, PhoneNumberRules::LEBANON_DIAL)
            && strlen($digits) > PhoneNumberRules::LEBANON_LOCAL_LENGTH;
    }

    private function normalizeInternationalDigits(string $digits): string
    {
        $e164 = PhoneNumberRules::stripLebanonTrunkZero('+'.$digits);

        if (! PhoneNumberRules::isLebanonE164($e164)) {
            return $e164;
        }

        $local = PhoneNumberRules::localDigitsAfterDial($e164, PhoneNumberRules::LEBANON_DIAL);

        // Country-code picker sends +961 + 7 local digits (e.g. 1844622 → +9611844622).
        // Bare-local entry already pads via format(); mirror that here for composed E.164
        // when the NSN is 7 digits but not a valid 03/landline prefix (starts with 3).
        if (strlen($local) === 7 && ! str_starts_with($local, '3')) {
            return '0'.$local;
        }

        return $e164;
    }
}
