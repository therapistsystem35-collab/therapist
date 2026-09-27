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

    /**
     * The window a period is compared against.
     *
     * A whole Mon–Sun week, calendar month or calendar year compares with the
     * previous whole one — so "vs last month" in September really is August,
     * all 31 days of it. Any other range compares with the equal-length run of
     * days immediately before it. (It used to always be equal-length days, so
     * September was compared with 2–31 August and still labelled "last month".)
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function previous(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        return match (self::shape($from, $to)) {
            'week' => [$from->copy()->subWeek(), $to->copy()->subWeek()],
            'month' => [
                $from->copy()->subMonthNoOverflow()->startOfMonth(),
                $from->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'year' => [$from->copy()->subYear()->startOfYear(), $from->copy()->subYear()->endOfYear()],
            default => [
                $from->copy()->subDays(self::dayCount($from, $to))->startOfDay(),
                $from->copy()->subDay()->endOfDay(),
            ],
        };
    }

    /**
     * How {@see previous()} reads in a sentence: "last week", "last month",
     * "last year", or "the previous 20 days" for anything else.
     */
    public static function comparisonLabel(Carbon $from, Carbon $to): string
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        return match (self::shape($from, $to)) {
            'week' => 'last week',
            'month' => 'last month',
            'year' => 'last year',
            default => self::dayCount($from, $to) === 1
                ? 'the previous day'
                : 'the previous '.self::dayCount($from, $to).' days',
        };
    }

    /**
     * Names the window itself, for sentences that mix time bases: "This week",
     * "This month", "This year" when it is the current one, otherwise
     * "Week of Sep 8", "September 2026", "2026" or "Sep 1 – Sep 20".
     */
    public static function describe(Carbon $from, Carbon $to, ?Carbon $now = null): string
    {
        $now ??= Carbon::now();
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $isCurrent = $now->between($from, $to);

        return match (self::shape($from, $to)) {
            'week' => $isCurrent ? 'This week' : 'Week of '.$from->format('M j'),
            'month' => $isCurrent ? 'This month' : $from->format('F Y'),
            'year' => $isCurrent ? 'This year' : $from->format('Y'),
            default => $from->isSameDay($to)
                ? $from->format('M j')
                : $from->format('M j').' – '.$to->format('M j'),
        };
    }

    /**
     * @return 'week'|'month'|'year'|'custom'
     */
    private static function shape(Carbon $from, Carbon $to): string
    {
        $days = self::dayCount($from, $to);

        if ($days === 7 && $from->isMonday()) {
            return 'week';
        }

        if ($from->day === 1 && $to->isSameDay($from->copy()->endOfMonth())) {
            return 'month';
        }

        if ($from->isSameDay($from->copy()->startOfYear()) && $to->isSameDay($from->copy()->endOfYear())) {
            return 'year';
        }

        return 'custom';
    }

    /**
     * Inclusive calendar-day count, independent of the time-of-day on either
     * end. Rounded, not truncated: across a DST change two midnights are 23 or
     * 25 hours apart, so the raw difference is a fraction off a whole day.
     */
    private static function dayCount(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay())) + 1;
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
