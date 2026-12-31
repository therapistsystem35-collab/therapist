<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Support;

/**
 * Pure number and label helpers behind the physio analytics widgets (AnalyticsService):
 * medians, series trimming, peaks, trend deltas and the no-show heat levels.
 */
final class AnalyticsSeriesMath
{
    /**
     * @param  list<float>  $values
     */
    public static function medianOf(array $values): float
    {
        sort($values);
        $count = count($values);
        $middle = intdiv($count, 2);

        return $count % 2 === 1
            ? $values[$middle]
            : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    /**
     * @param  list<string>  $labels
     * @param  array<string, list<int>>  $datasets
     * @return array{
     *     labels: list<string>,
     *     datasets: array<string, list<int>>,
     *     sparse: bool,
     * }
     */
    public static function trimPeriodSeries(array $labels, array $datasets): array
    {
        if ($labels === []) {
            return [
                'labels' => [],
                'datasets' => array_map(static fn (array $dataset): array => [], $datasets),
                'sparse' => true,
            ];
        }

        $lastNonZero = 0;
        foreach ($labels as $i => $label) {
            foreach ($datasets as $dataset) {
                if (($dataset[$i] ?? 0) > 0) {
                    $lastNonZero = $i;

                    break;
                }
            }
        }

        $trimTo = min($lastNonZero + 1, count($labels) - 1);
        $trimmedLabels = array_slice($labels, 0, $trimTo + 1);
        $trimmedDatasets = [];

        foreach ($datasets as $key => $dataset) {
            $trimmedDatasets[$key] = array_slice($dataset, 0, $trimTo + 1);
        }

        return [
            'labels' => $trimmedLabels,
            'datasets' => $trimmedDatasets,
            'sparse' => count($trimmedLabels) < 4,
        ];
    }

    public static function formatHourLabel(int $hour): string
    {
        if ($hour === 12) {
            return '12pm';
        }

        if ($hour < 12) {
            return $hour.'am';
        }

        return ($hour - 12).'pm';
    }

    /**
     * @param  list<int>  $counts
     * @return array{peak_index: int, peak_value: int}
     */
    public static function uniquePeakMeta(array $counts): array
    {
        if ($counts === []) {
            return ['peak_index' => -1, 'peak_value' => 0];
        }

        $peakValue = max($counts);
        $maxCount = count(array_filter($counts, static fn (int $v): bool => $v === $peakValue));

        if ($peakValue <= 0 || $maxCount !== 1) {
            return ['peak_index' => -1, 'peak_value' => $peakValue];
        }

        return [
            'peak_index' => (int) array_search($peakValue, $counts, true),
            'peak_value' => $peakValue,
        ];
    }

    public static function expandWeekdayLabel(string $label): string
    {
        return match ($label) {
            'Mon' => 'Monday',
            'Tue' => 'Tuesday',
            'Wed' => 'Wednesday',
            'Thu' => 'Thursday',
            'Fri' => 'Friday',
            'Sat' => 'Saturday',
            'Sun' => 'Sunday',
            default => '',
        };
    }

    /**
     * @return array{label: string, positive: bool}
     */
    public static function countTrendDelta(int $current, int $previous): array
    {
        $delta = $current - $previous;
        $sign = $delta > 0 ? '+' : '';

        return [
            'label' => $delta === 0 ? '0' : $sign.$delta,
            'positive' => $delta >= 0,
        ];
    }

    public static function percentOrNull(int $part, int $whole): ?int
    {
        return $whole > 0 ? (int) round(($part / $whole) * 100) : null;
    }

    /**
     * Heat level 0–4 for a no-show rate cell (null = no rated appointments).
     */
    public static function noShowLevel(?int $rate): int
    {
        return match (true) {
            $rate === null => 0,
            $rate === 0 => 1,
            $rate < 15 => 2,
            $rate < 30 => 3,
            default => 4,
        };
    }

    /**
     * @param  array<int, int>  $countsByValue  value => frequency
     */
    public static function medianFromCounts(array $countsByValue): ?int
    {
        $total = array_sum($countsByValue);

        if ($total === 0) {
            return null;
        }

        ksort($countsByValue);
        $midpoint = (int) ceil($total / 2);
        $running = 0;

        foreach ($countsByValue as $value => $count) {
            $running += $count;

            if ($running >= $midpoint) {
                return (int) $value;
            }
        }

        return null;
    }
}
