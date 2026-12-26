<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\HeatLevel;

/**
 * Peak hours: 48 half-hour slots of the practice day. Each slot's value is how
 * many sessions run at once in it on an average day of the period:
 * session minutes in the slot / 30 / days in the period.
 */
final class AdminPeakHoursAnalyticsService
{
    /** Half-hour slots in a day. */
    public const int SLOTS = 48;

    public const int SLOT_MINUTES = 30;

    /** The busiest window: 4 half hours = 2 hours. */
    public const int WINDOW_SLOTS = 4;

    /**
     * @param  array<int, int>  $minutes  slot => session minutes (slots without sessions may be omitted)
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function section(AnalyticsPeriod $period, array $minutes): array
    {
        $days = $period->effectiveLengthInDays();
        $raw = [];

        for ($slot = 0; $slot < self::SLOTS; $slot++) {
            $raw[$slot] = $minutes[$slot] ?? 0;
        }

        $totalMinutes = array_sum($raw);
        $maxMinutes = max($raw);
        $active = array_keys(array_filter($raw, static fn (int $value): bool => $value > 0));
        $peak = $maxMinutes > 0 ? (int) array_search($maxMinutes, $raw, true) : null;

        $slots = [];

        foreach ($raw as $slot => $value) {
            $slots[] = [
                'slot' => $slot,
                'start' => self::slotTime($slot),
                'end' => self::slotTime($slot + 1),
                'minutes' => $value,
                'average' => self::average($value, $days),
                'level' => HeatLevel::of($value, $maxMinutes),
                'peak' => $slot === $peak,
            ];
        }

        $window = $this->busiestWindow($raw);

        return [
            'view' => [
                'slots' => $slots,
                'days' => $days,
                'max_average' => self::average($maxMinutes, $days),
                'peak' => $peak !== null ? $slots[$peak] : null,
                'first' => $active !== [] ? $slots[$active[0]] : null,
                'last' => $active !== [] ? $slots[end($active)] : null,
                'busiest' => $window !== null ? [
                    'from_slot' => $window['start'],
                    'to_slot' => $window['start'] + self::WINDOW_SLOTS - 1,
                    'start' => self::slotTime($window['start']),
                    'end' => self::slotTime($window['start'] + self::WINDOW_SLOTS),
                    'share' => (int) round($window['minutes'] / $totalMinutes * 100),
                ] : null,
                'empty' => $totalMinutes === 0,
            ],
            'export' => [
                [
                    'title' => 'Peak hours',
                    'header' => ['Half hour', 'Sessions running at once (average day)', 'Session minutes'],
                    'rows' => array_map(static fn (array $slot): array => [$slot['start'].'-'.$slot['end'], $slot['average'], $slot['minutes']], $slots),
                ],
            ],
        ];
    }

    /**
     * The run of WINDOW_SLOTS slots with the most session minutes (earliest on a tie),
     * or null when the day has no sessions.
     *
     * @param  array<int, int>  $raw
     * @return array{start: int, minutes: int}|null
     */
    private function busiestWindow(array $raw): ?array
    {
        $best = null;
        $sum = array_sum(array_slice($raw, 0, self::WINDOW_SLOTS));

        for ($start = 0; $start <= self::SLOTS - self::WINDOW_SLOTS; $start++) {
            if ($start > 0) {
                // Slide the window one slot: add the slot entering, drop the one leaving.
                $sum += $raw[$start + self::WINDOW_SLOTS - 1] - $raw[$start - 1];
            }

            if ($sum > ($best['minutes'] ?? 0)) {
                $best = ['start' => $start, 'minutes' => $sum];
            }
        }

        return $best;
    }

    private static function average(int $minutes, int $days): float
    {
        return round($minutes / self::SLOT_MINUTES / $days, 2);
    }

    private static function slotTime(int $slot): string
    {
        $minutes = $slot * self::SLOT_MINUTES;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
