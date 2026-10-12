<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Core\Support\ByteFormatter;

final class AdminDashboardMetricFormatter
{
    public static function formatStorage(int $bytes): string
    {
        return ByteFormatter::compact($bytes);
    }

    public static function formatAverageStoragePerTherapist(int $totalBytes, int $therapistCount): string
    {
        if ($therapistCount <= 0) {
            return '0 B';
        }

        return self::formatStorage((int) round($totalBytes / $therapistCount));
    }

    public static function formatCompactCurrency(float $amount): string
    {
        $value = round($amount, 2);

        if ($value >= 1000) {
            return '$'.number_format($value / 1000, 1).'k';
        }

        if ($value === floor($value)) {
            return '$'.number_format($value, 0);
        }

        return '$'.number_format($value, 2);
    }
}
