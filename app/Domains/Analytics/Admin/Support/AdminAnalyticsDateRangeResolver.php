<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use Carbon\Carbon;

final class AdminAnalyticsDateRangeResolver
{
    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolve(string $period, string $dateFrom, string $dateTo): array
    {
        if (! blank($dateFrom) && ! blank($dateTo)) {
            return [
                Carbon::parse($dateFrom)->startOfDay(),
                Carbon::parse($dateTo)->endOfDay(),
            ];
        }

        $now = Carbon::now();

        return match ($period) {
            'daily' => [
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ],
            'weekly' => [
                $now->copy()->startOfWeek(Carbon::MONDAY),
                $now->copy()->endOfWeek(Carbon::SUNDAY),
            ],
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
            ],
            default => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };
    }
}
