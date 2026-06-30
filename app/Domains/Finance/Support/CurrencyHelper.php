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
}
