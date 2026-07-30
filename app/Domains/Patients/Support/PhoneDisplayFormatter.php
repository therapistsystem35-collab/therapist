<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

/**
 * Display-only phone formatting. Storage remains compact E.164 where normalized.
 */
final class PhoneDisplayFormatter
{
    /**
     * Format a stored phone for UI read-back.
     *
     * Lebanon E.164 (`+961` + 6–8 subscriber digits, optional spaces) →
     * `+961 XX XXX XXX`. Any other non-blank value is returned trimmed
     * unchanged (passthrough). Blank input returns `$empty`.
     */
    public function format(?string $phone, string $empty = ''): string
    {
        $trimmed = trim((string) ($phone ?? ''));

        if ($trimmed === '') {
            return $empty;
        }

        $compact = preg_replace('/\s+/', '', $trimmed) ?? $trimmed;

        if (preg_match('/^\+961(\d{6,8})$/', $compact, $matches) !== 1) {
            return $trimmed;
        }

        $subscriber = $matches[1];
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
}
