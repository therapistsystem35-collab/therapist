<?php

declare(strict_types=1);

namespace App\Core\Export;

use Carbon\Carbon;

final class ResolvesPeriodDateRange
{
    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function resolve(string $period, string $dateFrom, string $dateTo): array
    {
        if (! blank($dateFrom) && ! blank($dateTo)) {
            return [
                Carbon::parse($dateFrom)->startOfDay(),
                Carbon::parse($dateTo)->endOfDay(),
            ];
        }

        $now = Carbon::now();

        return match ($period) {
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

    public static function incomeStatementBucket(
        Carbon $from,
        Carbon $to,
        string $period,
        string $dateFrom,
        string $dateTo,
    ): string {
        if (! blank($dateFrom) && ! blank($dateTo)) {
            return 'day';
        }

        return match ($period) {
            'weekly' => 'day',
            'yearly' => 'month',
            default => 'week',
        };
    }
}
