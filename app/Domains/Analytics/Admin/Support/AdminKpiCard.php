<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Support;

use App\Core\Analytics\Support\AnalyticsBuckets;

/** Builds the array a KPI card renders from. */
final class AdminKpiCard
{
    /**
     * @param  array{labels: list<string>, values: list<int|float|null>}|null  $spark
     * @param  'event'|'state'  $kind  event metrics draw a bar sparkline, state metrics a line
     * @return array<string, mixed>
     */
    public static function make(
        string $key,
        string $label,
        int|float $value,
        int|float|null $previous = null,
        ?array $spark = null,
        ?string $note = null,
        ?array $secondary = null,
        bool $compare = true,
        string $suffix = '',
        string $kind = 'event',
        ?string $trendFrom = null,
    ): array {
        $hasSpark = $spark !== null && array_filter($spark['values'], static fn (mixed $v): bool => $v !== null) !== [];

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'previous' => $compare ? $previous : null,
            'change' => $compare && $previous !== null ? AnalyticsBuckets::change($value, $previous) : null,
            'spark' => $hasSpark ? $spark : null,
            'kind' => $kind,
            'trend_from' => $kind === 'state' && ! $hasSpark ? $trendFrom : null,
            'note' => $note,
            'secondary' => $secondary,
            'suffix' => $suffix,
        ];
    }

    /**
     * @param  array{labels: list<string>, series: array<string, list<int|float>>}  $filled
     * @return array{labels: list<string>, values: list<int|float|null>}
     */
    public static function sparkFrom(array $filled, string $column): array
    {
        return ['labels' => $filled['labels'], 'values' => $filled['series'][$column] ?? []];
    }

    /**
     * Flattens cards into export rows: metric, value, previous, change.
     *
     * @param  list<array<string, mixed>>  $cards
     * @return list<list<string|int|float|null>>
     */
    public static function exportRows(array $cards): array
    {
        return array_map(static fn (array $card): array => [
            $card['label'],
            $card['value'],
            $card['previous'],
            $card['change']['label'] ?? '',
        ], $cards);
    }
}
