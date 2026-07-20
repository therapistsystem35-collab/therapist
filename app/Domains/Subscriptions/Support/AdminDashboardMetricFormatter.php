<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

final class AdminDashboardMetricFormatter
{
    public static function formatStorageGb(int $bytes): string
    {
        return number_format($bytes / (1024 * 1024 * 1024), 2).' GB';
    }

    public static function formatStorageMb(int $bytes): string
    {
        return number_format($bytes / (1024 * 1024), 1).' MB';
    }

    public static function formatAverageStorageMbPerTherapist(int $totalBytes, int $therapistCount): string
    {
        if ($therapistCount <= 0) {
            return '0.0 MB avg';
        }

        $averageBytes = (int) round($totalBytes / $therapistCount);

        return self::formatStorageMb($averageBytes).' avg';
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
