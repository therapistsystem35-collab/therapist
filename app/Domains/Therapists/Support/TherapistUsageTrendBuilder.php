<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use Illuminate\Support\Carbon;

final class TherapistUsageTrendBuilder
{
    /**
     * @param  array<string, int|float>  $indexed
     * @return list<array{date: string, label: string, value: float}>
     */
    public static function fillDailySeries(Carbon $from, Carbon $to, array $indexed): array
    {
        $result = [];
        $current = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();

        while ($current->lte($end)) {
            $key = $current->toDateString();
            $result[] = [
                'date' => $key,
                'label' => $current->format('M d'),
                'value' => (float) ($indexed[$key] ?? 0),
            ];
            $current->addDay();
        }

        return $result;
    }

    /**
     * @return array{
     *     from: string,
     *     to: string,
     *     patients: array{labels: list<string>, values: list<float>, has_data: bool},
     *     storage: array{labels: list<string>, values: list<float>, has_data: bool},
     * }
     */
    public static function emptyTrends(int $days = 30): array
    {
        $safeDays = max(1, $days);
        $to = Carbon::today();
        $from = $to->copy()->subDays($safeDays - 1)->startOfDay();
        $series = self::fillDailySeries($from, $to, []);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'patients' => [
                'labels' => self::extractLabels($series),
                'values' => self::extractValues($series),
                'has_data' => false,
            ],
            'storage' => [
                'labels' => self::extractLabels($series),
                'values' => self::extractValues($series),
                'has_data' => false,
            ],
        ];
    }

    /**
     * @param  list<array{date: string, label: string, value: float}>  $series
     */
    public static function seriesHasData(array $series): bool
    {
        foreach ($series as $point) {
            if (($point['value'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{date: string, label: string, value: float}>  $series
     * @return list<string>
     */
    public static function extractLabels(array $series): array
    {
        return array_map(
            static fn (array $point): string => (string) $point['label'],
            $series,
        );
    }

    /**
     * @param  list<array{date: string, label: string, value: float}>  $series
     * @return list<float>
     */
    public static function extractValues(array $series): array
    {
        return array_map(
            static fn (array $point): float => (float) $point['value'],
            $series,
        );
    }
}
