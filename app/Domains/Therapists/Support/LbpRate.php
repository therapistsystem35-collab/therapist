<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

/**
 * The USD → LBP rate as typed on the Practice tab ("89,500", "89.500", "89500.00") and as shown back.
 */
final class LbpRate
{
    /** A whole number, or NAN when the text is not a number; empty text is 0. */
    public static function parse(string $value): float
    {
        $normalized = trim(preg_replace('/\s+/u', '', $value) ?? $value);

        if ($normalized === '') {
            return 0.0;
        }

        if (str_contains($normalized, '.')) {
            [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');
            $normalized = preg_match('/^0+$/', $fraction) === 1 ? $whole : $normalized;
        }

        $normalized = str_replace(',', '', $normalized);

        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
        }

        if (! is_numeric($normalized)) {
            return NAN;
        }

        return (float) (int) round((float) $normalized);
    }

    public static function isValid(float $rate): bool
    {
        return is_finite($rate) && $rate >= 1;
    }

    public static function format(float|int|string|null $rate): string
    {
        return number_format((int) round((float) ($rate ?? 0)), 0, '.', ',');
    }
}
