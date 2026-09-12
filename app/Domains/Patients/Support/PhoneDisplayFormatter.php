<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * Display-only phone formatting. Storage remains compact E.164 where normalized.
 */
final class PhoneDisplayFormatter
{
    /**
     * Format a stored phone for UI read-back and patient-facing message text.
     *
     * Compact Lebanon E.164 (`+961…`) → `+961 XX XXX XXX` (or landline trunk
     * display for 7-digit NSN starting with 3). Other `+` E.164 → country code
     * plus spaced NSN. Bare 7/8-digit locals (no leading `+`) → national
     * grouping only (`xx xxx xxx` / `xx xxx xx`) — never invent a `+` or
     * country code. Storage is not changed.
     */
    public function format(?string $phone, string $empty = ''): string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return $empty;
        }

        $compact = preg_replace('/\s+/', '', $trimmed) ?? $trimmed;

        if (str_starts_with($compact, '+')) {
            if (preg_match('/^\+961(\d{7,8})$/', $compact, $matches) === 1) {
                return $this->formatLebanonSubscriber($matches[1]);
            }

            if (str_starts_with($compact, '+961')) {
                return $trimmed;
            }

            if (preg_match('/^\+(\d{6,15})$/', $compact, $matches) === 1) {
                return $this->formatInternationalCompact('+'.$matches[1]);
            }

            return $trimmed;
        }

        if (preg_match('/^\d{8}$/', $compact) === 1) {
            return $this->formatNationalEightDigitLocal($compact);
        }

        if (preg_match('/^\d{7}$/', $compact) === 1) {
            return $this->formatNationalSevenDigitLocal($compact);
        }

        return $trimmed;
    }

    private function formatLebanonSubscriber(string $subscriber): string
    {
        if (strlen($subscriber) === 7 && str_starts_with($subscriber, '3')) {
            return '+961 '.$this->formatNationalEightDigitLocal('0'.$subscriber);
        }

        if (strlen($subscriber) === 7) {
            return '+961 '.$this->formatNationalSevenDigitLocal($subscriber);
        }

        $part1 = substr($subscriber, 0, 2);
        $part2 = substr($subscriber, 2, 3);
        $part3 = substr($subscriber, 5);

        $display = '+961 '.$part1;
        if ($part2 !== '') {
            $display .= ' '.$part2;
        }
        if ($part3 !== '') {
            $display .= ' '.$part3;
        }

        return $display;
    }

    private function formatNationalEightDigitLocal(string $digits): string
    {
        return substr($digits, 0, 2).' '.substr($digits, 2, 3).' '.substr($digits, 5);
    }

    private function formatNationalSevenDigitLocal(string $digits): string
    {
        return substr($digits, 0, 2).' '.substr($digits, 2, 3).' '.substr($digits, 5);
    }

    private function formatInternationalCompact(string $e164): string
    {
        $digits = substr($e164, 1);

        if ($digits === '') {
            return $e164;
        }

        $dial = $this->longestMatchingDial($digits);

        if ($dial === null) {
            return $this->groupDigitsInThrees('+'.$digits);
        }

        $nsn = substr($digits, strlen($dial));

        if ($nsn === '') {
            return '+'.$dial;
        }

        return '+'.$dial.' '.$this->groupDigitsInThrees($nsn);
    }

    private function longestMatchingDial(string $digits): ?string
    {
        $dials = [];

        foreach (PhoneCountryHelper::countries() as $country) {
            $dial = (string) ($country['dial'] ?? '');

            if ($dial !== '') {
                $dials[$dial] = true;
            }
        }

        $dials['1'] = true;
        $dials['7'] = true;
        $dials['44'] = true;

        $candidates = array_map('strval', array_keys($dials));
        usort($candidates, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($candidates as $dial) {
            if (str_starts_with($digits, $dial) && strlen($digits) > strlen($dial)) {
                return $dial;
            }
        }

        return null;
    }

    private function groupDigitsInThrees(string $digits): string
    {
        if ($digits === '') {
            return '';
        }

        $parts = str_split($digits, 3);

        if (count($parts) > 1 && strlen((string) end($parts)) === 1) {
            $last = array_pop($parts);
            $previous = array_pop($parts);
            $parts[] = $previous.$last;
        }

        return implode(' ', $parts);
    }
}
