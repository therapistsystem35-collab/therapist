<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

final class PhoneE164Normalizer
{
    /**
     * Accept national 7/8-digit Lebanese forms (with optional leading 0) and return canonical E.164.
     */
    public function normalizeLebaneseLocal(?string $input): ?string
    {
        $trimmed = trim((string) ($input ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->digits($trimmed);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) < PhoneNumberRules::LEBANON_LOCAL_MIN_LENGTH
            || strlen($digits) > PhoneNumberRules::LEBANON_LOCAL_MAX_LENGTH) {
            return null;
        }

        $local = $digits[0] === '0' ? substr($digits, 1) : $digits;

        if ($local === '') {
            return null;
        }

        return '+'.PhoneNumberRules::LEBANON_DIAL.$local;
    }

    /**
     * Accept full E.164 (or compact international digits) and return canonical E.164 without
     * demoting valid stored Lebanese numbers to bare local form.
     */
    public function normalizeInternationalE164(?string $input): ?string
    {
        $trimmed = trim((string) ($input ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $digits = $this->digits($trimmed);

        if ($digits === '') {
            return null;
        }

        if ($digits === PhoneNumberRules::LEBANON_DIAL) {
            return null;
        }

        $e164 = PhoneNumberRules::stripLebanonTrunkZero('+'.$digits);

        if (! str_starts_with($e164, '+')) {
            return null;
        }

        return $e164;
    }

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

        if ($this->shouldUseInternationalPath($trimmed, $digits)) {
            $e164 = $this->normalizeInternationalE164($trimmed);

            return $e164 === null ? $trimmed : $this->toLegacyStorageFromInternational($e164);
        }

        if (strlen($digits) === PhoneNumberRules::LEBANON_LOCAL_MIN_LENGTH
            || strlen($digits) === PhoneNumberRules::LEBANON_LOCAL_MAX_LENGTH) {
            $e164 = $this->normalizeLebaneseLocal($trimmed);

            return $e164 === null ? $trimmed : $this->toBareLocalFromE164($e164);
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

        if ($this->shouldUseInternationalPath($trimmed, $digits)) {
            return $this->normalizeInternationalE164($trimmed);
        }

        if (strlen($digits) === PhoneNumberRules::LEBANON_LOCAL_MIN_LENGTH
            || strlen($digits) === PhoneNumberRules::LEBANON_LOCAL_MAX_LENGTH) {
            $e164 = $this->normalizeLebaneseLocal($trimmed);

            return $e164 === null ? $trimmed : $this->toBareLocalFromE164($e164);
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

    private function shouldUseInternationalPath(string $trimmed, string $digits): bool
    {
        return str_starts_with($trimmed, '+') || $this->isInternationalDigits($digits);
    }

    private function isInternationalDigits(string $digits): bool
    {
        return str_starts_with($digits, PhoneNumberRules::LEBANON_DIAL)
            && strlen($digits) > PhoneNumberRules::LEBANON_LOCAL_LENGTH;
    }

    /**
     * Bare 7/8-digit local storage shape from canonical Lebanese E.164.
     */
    private function toBareLocalFromE164(string $e164): string
    {
        $local = PhoneNumberRules::localDigitsAfterDial($e164, PhoneNumberRules::LEBANON_DIAL);

        if ($local === '') {
            return $e164;
        }

        if (strlen($local) === PhoneNumberRules::LEBANON_LOCAL_MAX_LENGTH) {
            return $local;
        }

        return '0'.$local;
    }

    /**
     * Legacy storage shape for values that entered through the international path (format()).
     */
    private function toLegacyStorageFromInternational(string $e164): string
    {
        if (! PhoneNumberRules::isLebanonE164($e164)) {
            return $e164;
        }

        $local = PhoneNumberRules::localDigitsAfterDial($e164, PhoneNumberRules::LEBANON_DIAL);
        $length = strlen($local);

        if ($length === PhoneNumberRules::LEBANON_LOCAL_MAX_LENGTH) {
            return $e164;
        }

        if ($length === PhoneNumberRules::LEBANON_LOCAL_MIN_LENGTH) {
            if (str_starts_with($local, '3') || str_starts_with($local, '7')) {
                return $e164;
            }

            return '0'.$local;
        }

        return $e164;
    }
}
