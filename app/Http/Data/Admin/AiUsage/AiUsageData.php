<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/ai-usage: AI requests and tokens, charts and one page of the request log. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AiUsageData extends Data
{
    private const array PERIODS = ['weekly', 'monthly', 'yearly'];

    /**
     * @param  list<AiUsageRequestData>  $requests
     */
    public function __construct(
        public AiUsageSummaryData $summary,
        public AiUsageChartsData $charts,
        public array $requests,
        public bool $hasAnyRequests,
        public AiUsageCacheData $cache,
        public AiUsageFiltersData $filters,
        public string $periodLabel,
    ) {}

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $dailyTokens
     * @param  array<string, mixed>  $labelSplit
     * @param  LengthAwarePaginator<int, array<string, int|string>>  $requests
     */
    public static function forPage(
        array $summary,
        array $dailyTokens,
        array $labelSplit,
        LengthAwarePaginator $requests,
        bool $hasAnyRequests,
        int $cacheSeconds,
        string $period,
        string $dateFrom,
        string $dateTo,
        string $label,
        string $status,
    ): self {
        $period = in_array($period, self::PERIODS, true) ? $period : 'monthly';
        $minutes = (int) round($cacheSeconds / 60);

        return new self(
            summary: AiUsageSummaryData::from($summary),
            charts: new AiUsageChartsData(AiUsageDailyData::from($dailyTokens), AiUsageSplitData::from($labelSplit)),
            requests: array_map(AiUsageRequestData::forRow(...), array_values($requests->items())),
            hasAnyRequests: $hasAnyRequests,
            cache: new AiUsageCacheData(
                seconds: $cacheSeconds,
                label: $minutes >= 1
                    ? 'Metrics cached for '.$minutes.' minute'.($minutes === 1 ? '' : 's')
                    : 'Metrics cached for '.$cacheSeconds.' seconds',
            ),
            filters: new AiUsageFiltersData(
                period: $period,
                dateFrom: $dateFrom,
                dateTo: $dateTo,
                label: in_array($label, ['all', 'request_1', 'request_2'], true) ? $label : 'all',
                status: in_array($status, ['all', 'success', 'failed'], true) ? $status : 'all',
                hasActiveFilters: $dateFrom !== '' || $dateTo !== ''
                    || ! in_array($label, ['', 'all'], true)
                    || ! in_array($status, ['', 'all'], true)
                    || $period !== 'monthly',
            ),
            periodLabel: $dateFrom === '' || $dateTo === '' ? $period : $dateFrom.' to '.$dateTo,
        );
    }
}
