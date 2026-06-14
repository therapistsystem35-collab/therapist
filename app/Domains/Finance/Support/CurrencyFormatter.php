<?php

declare(strict_types=1);

namespace App\Domains\Finance\Support;

class CurrencyFormatter
{
    /**
     * Format an amount according to the given currency code.
     *
     * Known limitation: switching currency in Settings does not convert historical
     * transaction amounts. Old figures display with the new currency symbol/formatting
     * but the underlying numeric values are unchanged.
     */
    public static function format(float $amount, string $currency): string
    {
        return match ($currency) {
            'LBP'   => number_format($amount, 0).' L.L.', // no decimals — LBP magnitude
            default => '$'.number_format($amount, 2),      // USD
        };
    }
}
