<?php

declare(strict_types=1);

namespace App\Core\Export;

use Carbon\Carbon;

/**
 * The one period definition for every analytics / reporting surface.
 * Weeks run Monday to Sunday everywhere (Analysis, dashboard, appointment
 * stat cards, daily briefing, Income Statement, exports, Admin Analytics).
 */
final class ResolvesPeriodDateRange
{
    /**
     * Monday 00:00 to Sunday 23:59:59 of the week containing $now.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function currentWeek(?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        return [
            $now->copy()->startOfWeek(Carbon::MONDAY),
            $now->copy()->endOfWeek(Carbon::SUNDAY),
        ];
    }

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
            'weekly' => self::currentWeek($now),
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
