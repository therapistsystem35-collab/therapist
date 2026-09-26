<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Services;

use App\Core\AgenticAi\DTO\AiUsageFilterData;
use App\Core\AgenticAi\DTO\AiUsageRequestRowData;
use App\Core\AgenticAi\DTO\AiUsageSummaryData;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRequestRepository;
use App\Core\AgenticAi\Support\AiUsageAdminCache;
use App\Core\AgenticAi\Support\AiUsageDateRangeResolver;
use App\Core\AgenticAi\Support\AiUsageLabel;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

final class AiUsageAdminService
{
    public const int CACHE_TTL_SECONDS = 60;

    private const array LABELS = ['all', 'request_1', 'request_2'];

    private const array STATUSES = ['all', 'success', 'failed'];

    public function __construct(
        private readonly CaseAgentBriefRequestRepository $requestRepository,
        private readonly AiUsageDateRangeResolver $dateRangeResolver,
    ) {}

    public function cacheTtlSeconds(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function buildFilter(
        string $period,
        string $dateFrom,
        string $dateTo,
        string $label = 'all',
        string $status = 'all',
    ): AiUsageFilterData {
        [$from, $to] = $this->dateRangeResolver->resolve($period, $dateFrom, $dateTo);

        return new AiUsageFilterData(
            from: $from,
            to: $to,
            label: in_array($label, self::LABELS, true) ? $label : 'all',
            status: in_array($status, self::STATUSES, true) ? $status : 'all',
        );
    }

    /**
     * @return array<string, int|string|bool>
     */
    public function getSummary(AiUsageFilterData $filter): array
    {
        $key = $this->cacheKey('summary', $filter);
        $cached = cache()->get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $summary = $this->summaryToArray($this->buildSummary($filter));
        cache()->put($key, $summary, self::CACHE_TTL_SECONDS);

        return $summary;
    }

    /**
     * @return array{has_data: bool, labels: list<string>, prompt: list<int>, completion: list<int>, total: list<int>, requests: list<int>}
     */
    public function getDailyChart(AiUsageFilterData $filter): array
    {
        return cache()->remember(
            $this->cacheKey('daily', $filter),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildDailyChart($filter),
        );
    }

    /**
     * @return array{has_data: bool, donut_data: list<array{label: string, value: int, color: string}>}
     */
    public function getLabelChart(AiUsageFilterData $filter): array
    {
        return cache()->remember(
            $this->cacheKey('labels', $filter),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->buildLabelChart($filter),
        );
    }

    /**
     * @return LengthAwarePaginator<int, array<string, int|string>>
     */
    public function paginate(AiUsageFilterData $filter, int $page, int $perPage): LengthAwarePaginator
    {
        $page = max(1, $page);
        $rows = $this->requestRepository->paginateForAdmin($filter, $page, $perPage);

        $mapped = $rows->getCollection()
            ->map(fn (CaseAgentBriefRequest $row): array => $this->rowToArray($this->presentRow($row)))
            ->values();

        return new Paginator(
            $mapped,
            $rows->total(),
            $rows->perPage(),
            $rows->currentPage(),
            [
                'path' => Paginator::resolveCurrentPath(),
                'pageName' => 'aiUsagePage',
            ],
        );
    }

    public function hasAnyRequests(): bool
    {
        return $this->requestRepository->existsAny();
    }

    private function buildSummary(AiUsageFilterData $filter): AiUsageSummaryData
    {
        $current = $this->requestRepository->summarize($filter);
        [$previousFrom, $previousTo] = $this->previousPeriod($filter->from, $filter->to);
        $previous = $this->requestRepository->summarize(new AiUsageFilterData(
            from: $previousFrom,
            to: $previousTo,
            label: $filter->label,
            status: $filter->status,
        ));

        $requestTrend = $this->countTrendDelta($current['request_count'], $previous['request_count']);
        $tokenTrend = $this->countTrendDelta($current['total_tokens'], $previous['total_tokens']);

        return new AiUsageSummaryData(
            requestCount: $current['request_count'],
            successCount: $current['success_count'],
            failedCount: $current['failed_count'],
            promptTokens: $current['prompt_tokens'],
            completionTokens: $current['completion_tokens'],
            totalTokens: $current['total_tokens'],
            therapistCount: $current['therapist_count'],
            requestTrend: $requestTrend['label'],
            requestTrendUp: $requestTrend['positive'],
            tokenTrend: $tokenTrend['label'],
            tokenTrendUp: $tokenTrend['positive'],
        );
    }

    /**
     * @return array{has_data: bool, labels: list<string>, prompt: list<int>, completion: list<int>, total: list<int>, requests: list<int>}
     */
    private function buildDailyChart(AiUsageFilterData $filter): array
    {
        $buckets = $this->requestRepository->dailyBuckets($filter, $this->shouldGroupByDay($filter));
        $hasData = array_sum(array_column($buckets, 'request_count')) > 0;

        if (! $hasData) {
            return [
                'has_data' => false,
                'labels' => [],
                'prompt' => [],
                'completion' => [],
                'total' => [],
                'requests' => [],
            ];
        }

        return [
            'has_data' => true,
            'labels' => array_column($buckets, 'label'),
            'prompt' => array_map(static fn (array $bucket): int => $bucket['prompt_tokens'], $buckets),
            'completion' => array_map(static fn (array $bucket): int => $bucket['completion_tokens'], $buckets),
            'total' => array_map(static fn (array $bucket): int => $bucket['total_tokens'], $buckets),
            'requests' => array_map(static fn (array $bucket): int => $bucket['request_count'], $buckets),
        ];
    }

    /**
     * @return array{has_data: bool, donut_data: list<array{label: string, value: int, color: string}>}
     */
    private function buildLabelChart(AiUsageFilterData $filter): array
    {
        $rows = $this->requestRepository->labelSplit($filter);
        $hasData = array_sum(array_column($rows, 'total_tokens')) > 0
            || array_sum(array_column($rows, 'request_count')) > 0;

        if (! $hasData) {
            return [
                'has_data' => false,
                'donut_data' => [],
            ];
        }

        return [
            'has_data' => true,
            'donut_data' => array_map(
                static fn (array $row): array => [
                    'label' => AiUsageLabel::display($row['label']),
                    'value' => $row['total_tokens'] > 0 ? $row['total_tokens'] : $row['request_count'],
                    'color' => AiUsageLabel::color($row['label']),
                ],
                $rows,
            ),
        ];
    }

    private function presentRow(CaseAgentBriefRequest $row): AiUsageRequestRowData
    {
        $createdAt = $row->created_at;
        $status = $row->status instanceof CaseAgentBriefRequestStatus
            ? $row->status
            : CaseAgentBriefRequestStatus::tryFrom((string) $row->status);

        return new AiUsageRequestRowData(
            id: (int) $row->id,
            createdAt: $createdAt?->timezone(config('app.timezone'))->format('M j, g:i A') ?? '—',
            createdAtFull: $createdAt?->timezone(config('app.timezone'))->toDayDateTimeString() ?? 'Time not recorded',
            therapistName: filled($row->therapist?->fullName())
                ? (string) $row->therapist->fullName()
                : 'Therapist #'.(int) $row->therapist_id,
            label: (string) $row->label,
            labelDisplay: AiUsageLabel::display((string) $row->label),
            status: $status?->value ?? 'failed',
            statusDisplay: $status === CaseAgentBriefRequestStatus::Success ? 'Success' : 'Failed',
            model: (string) $row->model,
            promptTokens: (int) $row->prompt_tokens,
            completionTokens: (int) $row->completion_tokens,
            totalTokens: (int) $row->total_tokens,
            durationMs: (int) $row->duration_ms,
            durationLabel: $this->formatDuration((int) $row->duration_ms),
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function rowToArray(AiUsageRequestRowData $row): array
    {
        return [
            'id' => $row->id,
            'created_at' => $row->createdAt,
            'created_at_full' => $row->createdAtFull,
            'therapist_name' => $row->therapistName,
            'label' => $row->label,
            'label_display' => $row->labelDisplay,
            'status' => $row->status,
            'status_display' => $row->statusDisplay,
            'model' => $row->model,
            'prompt_tokens' => $row->promptTokens,
            'completion_tokens' => $row->completionTokens,
            'total_tokens' => $row->totalTokens,
            'duration_ms' => $row->durationMs,
            'duration_label' => $row->durationLabel,
        ];
    }

    /**
     * @return array<string, int|string|bool>
     */
    private function summaryToArray(AiUsageSummaryData $summary): array
    {
        return [
            'request_count' => $summary->requestCount,
            'success_count' => $summary->successCount,
            'failed_count' => $summary->failedCount,
            'prompt_tokens' => $summary->promptTokens,
            'completion_tokens' => $summary->completionTokens,
            'total_tokens' => $summary->totalTokens,
            'therapist_count' => $summary->therapistCount,
            'request_trend' => $summary->requestTrend,
            'request_trend_up' => $summary->requestTrendUp,
            'token_trend' => $summary->tokenTrend,
            'token_trend_up' => $summary->tokenTrendUp,
        ];
    }

    private function shouldGroupByDay(AiUsageFilterData $filter): bool
    {
        return $filter->from->copy()->startOfDay()->diffInDays($filter->to->copy()->startOfDay()) + 1 <= 31;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function previousPeriod(Carbon $from, Carbon $to): array
    {
        $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

        return [
            $from->copy()->subDays($days)->startOfDay(),
            $from->copy()->subSecond(),
        ];
    }

    /**
     * @return array{label: string, positive: bool}
     */
    private function countTrendDelta(int $current, int $previous): array
    {
        $delta = $current - $previous;

        if ($delta === 0) {
            return ['label' => '0 vs prior period', 'positive' => false];
        }

        $sign = $delta > 0 ? '+' : '';

        return [
            'label' => "{$sign}".number_format($delta).' vs prior period',
            'positive' => $delta > 0,
        ];
    }

    private function formatDuration(int $milliseconds): string
    {
        if ($milliseconds >= 1000) {
            return number_format($milliseconds / 1000, 1).'s';
        }

        return $milliseconds.'ms';
    }

    private function cacheKey(string $segment, AiUsageFilterData $filter): string
    {
        return sprintf(
            '%s:%d:%s:%s:%s:%s:%s',
            AiUsageAdminCache::PREFIX,
            AiUsageAdminCache::version(),
            $segment,
            $filter->from->toDateString(),
            $filter->to->toDateString(),
            $filter->label,
            $filter->status,
        );
    }
}
