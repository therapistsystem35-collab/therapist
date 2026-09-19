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
     * Same LBP→storage conversion used by Income Statement Quick Entry.
     */
    public static function resolveStorageAmount(float $displayAmount, string $currency, float $lbpRate): float
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return round($displayAmount / $lbpRate, 2);
        }

        return round($displayAmount, 2);
    }

    /**
     * Inverse of {@see resolveStorageAmount()} for display purposes.
     */
    public static function formatStorageAmount(float $storageAmount, string $currency, float $lbpRate): string
    {
        $symbol = self::symbol($currency);

        if ($currency === 'LBP' && $lbpRate > 0) {
            return $symbol.' '.number_format((int) round($storageAmount * $lbpRate, 0), 0, '.', ',');
        }

        return $symbol.number_format($storageAmount, 2, '.', ',');
    }

    /**
     * Storage → editable form amount (no currency symbol).
     */
    public static function formatAmountForEntry(float $storageAmount, string $currency, float $lbpRate): string
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return (string) (int) round($storageAmount * $lbpRate, 0);
        }

        return number_format($storageAmount, 2, '.', '');
    }

    /**
     * Smallest display amount that still persists as at least $0.01 storage.
     */
    public static function minimumDisplayAmount(string $currency, float $lbpRate): float
    {
        if ($currency === 'LBP' && $lbpRate > 0) {
            return (float) ceil(0.01 * $lbpRate);
        }

        return 0.01;
    }
}
