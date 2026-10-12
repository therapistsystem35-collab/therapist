<?php

declare(strict_types=1);

namespace App\Core\Analytics\Support;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Support\Collection;

/** SQL bucket keys and zero-fill helpers shared by every analytics series. */
final class AnalyticsBuckets
{
    /** SQL expression yielding the bucket key (matches AnalyticsPeriod::bucketKeys()) for a date/timestamp column. */
    public static function keySql(AnalyticsPeriod $period, string $column): string
    {
        return match ($period->bucketUnit()) {
            'day' => "TO_CHAR({$column}, 'YYYY-MM-DD')",
            'week' => "TO_CHAR(DATE_TRUNC('week', {$column}), 'YYYY-MM-DD')",
            default => "TO_CHAR({$column}, 'YYYY-MM')",
        };
    }

    /**
     * Aligns grouped rows to the period skeleton. Buckets without rows are zero.
     *
     * @param  Collection<int|string, object>|iterable<object>  $rows  Objects with a `bucket_key` property.
     * @param  list<string>  $columns  Numeric properties to carry.
     * @return array{keys: list<string>, labels: list<string>, partial: list<bool>, series: array<string, list<int|float>>}
     */
    public static function fill(AnalyticsPeriod $period, iterable $rows, array $columns): array
    {
        $indexed = collect($rows)->keyBy('bucket_key');
        $skeleton = $period->bucketKeys();
        $series = array_fill_keys($columns, []);

        foreach ($skeleton as $bucket) {
            $row = $indexed->get($bucket['key']);

            foreach ($columns as $column) {
                $value = $row->{$column} ?? 0;
                $series[$column][] = is_numeric($value) && (string) (int) $value === (string) $value ? (int) $value : (float) $value;
            }
        }

        return [
            'keys' => array_column($skeleton, 'key'),
            'labels' => array_column($skeleton, 'label'),
            'partial' => array_column($skeleton, 'partial'),
            'series' => $series,
        ];
    }

    /**
     * @param  list<int|float>  $values
     * @return list<int|float>
     */
    public static function cumulative(array $values, int|float $baseline): array
    {
        $running = $baseline;

        return array_map(static function (int|float $value) use (&$running): int|float {
            $running += $value;

            return $running;
        }, $values);
    }

    /** Percent change for KPI cards: null when no comparison, 'new' when previous is zero. */
    public static function change(int|float $current, int|float|null $previous): ?array
    {
        if ($previous === null) {
            return null;
        }

        $absolute = $current - $previous;

        if ($previous == 0) {
            return [
                'direction' => $current > 0 ? 'new' : 'flat',
                'percent' => null,
                'absolute' => $absolute,
                'label' => $current > 0 ? 'new' : 'No change',
            ];
        }

        $percent = round(($absolute / abs($previous)) * 100, 1);

        if ($absolute == 0) {
            return ['direction' => 'flat', 'percent' => 0.0, 'absolute' => 0, 'label' => 'No change'];
        }

        return [
            'direction' => $absolute > 0 ? 'up' : ($absolute < 0 ? 'down' : 'flat'),
            'percent' => $percent,
            'absolute' => $absolute,
            'label' => ($percent > 0 ? '+' : '').number_format($percent, 1).'%',
        ];
    }
}
