<?php

declare(strict_types=1);

namespace App\Domains\Finance\Support;

class CurrencyHelper
{
    private const MAP = [
        'USD' => '$',
        'LBP' => 'L.L',
    ];

    public static function symbol(string $isoCode): string
    {
        return self::MAP[strtoupper($isoCode)] ?? $isoCode;
    }

    /**
     * Same normalization used by Income Statement Quick Entry before storage conversion.
     */
    public static function normalizeAmountInput(string $amount): string
    {
        return str_replace(',', '', trim($amount));
    }

    /**
     * Same LBP→storage conversion used by Income Statement Quick Entry
     * (`IncomeStatement::resolveStorageAmount`).
     */
    public static function resolveStorageAmount(float $displayAmount, string $currency, float $lbpRate): float
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return round($displayAmount / $lbpRate, 2);
        }

        return round($displayAmount, 2);
    }
}
