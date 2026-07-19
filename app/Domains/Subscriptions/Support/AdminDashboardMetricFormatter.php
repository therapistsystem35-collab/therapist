<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

final class AdminDashboardMetricFormatter
{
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
