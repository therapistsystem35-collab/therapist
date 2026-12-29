<?php

declare(strict_types=1);

namespace App\Core\Analytics\Support;

/**
 * Peak hours over the 24-hour day, for the half-circle chart: 48 half-hour slots.
 * A slot's value is how many sessions run at once in it on an average day of the
 * period: session minutes in the slot / 30 / days in the period.
 */
final class HalfHourPeakHours
{
    /** Half-hour slots in a day. */
    public const int SLOTS = 48;

    public const int SLOT_MINUTES = 30;

    /** The busiest window: 4 half hours = 2 hours. */
    public const int WINDOW_SLOTS = 4;

    /**
     * Postgres select of session minutes per slot, from a subquery with `session_time`
     * (time) and `duration` (minutes) columns. A session counts in every slot it runs
     * through, cut at 24:00. Columns: slot, minutes. Slots without sessions are absent.
     */
    public static function minutesSql(string $sessionsSql): string
    {
        return <<<SQL
            WITH timed AS (
                SELECT
                    FLOOR(EXTRACT(EPOCH FROM session_time) / 60)::int AS start_min,
                    LEAST(FLOOR(EXTRACT(EPOCH FROM session_time) / 60)::int + GREATEST(COALESCE(duration, 0), 0), 1440) AS end_min
                FROM ({$sessionsSql}) AS sessions
            )
            SELECT slots.slot AS slot, SUM(LEAST(timed.end_min, (slots.slot + 1) * 30) - GREATEST(timed.start_min, slots.slot * 30)) AS minutes
            FROM timed
            CROSS JOIN LATERAL generate_series(timed.start_min / 30, (timed.end_min - 1) / 30) AS slots(slot)
            WHERE timed.end_min > timed.start_min
            GROUP BY slots.slot
            SQL;
    }

    /**
     * @param  array<int, int>  $minutes  slot => session minutes (slots without sessions may be omitted)
     * @return array{
     *     slots: list<array{slot: int, start: string, end: string, minutes: int, average: float, level: int, peak: bool}>,
     *     days: int,
     *     max_average: float,
     *     peak: array<string, mixed>|null,
     *     first: array<string, mixed>|null,
     *     last: array<string, mixed>|null,
     *     busiest: array{from_slot: int, to_slot: int, start: string, end: string, share: int}|null,
     *     empty: bool
     * }
     */
    public static function build(array $minutes, int $days): array
    {
        $days = max(1, $days);
        $raw = [];

        for ($slot = 0; $slot < self::SLOTS; $slot++) {
            $raw[$slot] = max(0, (int) ($minutes[$slot] ?? 0));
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

        $window = self::busiestWindow($raw);

        return [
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
        ];
    }

    /**
     * The run of WINDOW_SLOTS slots with the most session minutes (earliest on a tie),
     * or null when the day has no sessions.
     *
     * @param  array<int, int>  $raw
     * @return array{start: int, minutes: int}|null
     */
    private static function busiestWindow(array $raw): ?array
    {
        $best = null;
        $sum = array_sum(array_slice($raw, 0, self::WINDOW_SLOTS));

        for ($start = 0; $start <= self::SLOTS - self::WINDOW_SLOTS; $start++) {
            if ($start > 0) {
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
