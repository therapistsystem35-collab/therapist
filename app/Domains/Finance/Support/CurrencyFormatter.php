<?php

declare(strict_types=1);

namespace App\Domains\Finance\Support;

class CurrencyFormatter
{
    /**
     * Format an amount according to the given currency code.
     *
     * For LBP, the stored amount (USD) is multiplied by $rate before formatting.
     * The rate defaults to 1 so callers that don't supply it get raw formatting
     * (safe fallback — avoids silent zeroing of existing call-sites during migration).
     *
     * Known limitation: switching currency in Settings does not convert historical
     * transaction amounts. Old figures display with the new currency symbol/formatting
     * but the underlying numeric values are unchanged.
     */
    public static function format(float $amount, string $currency, float $rate = 1.0): string
    {
        return match ($currency) {
            'LBP'   => number_format($amount * $rate, 0).' L.L',
            default => '$'.number_format($amount, 2),
        };
    }
}
