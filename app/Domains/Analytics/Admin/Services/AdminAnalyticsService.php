<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistAnalyticsRepository;
use App\Domains\Analytics\Admin\Interface\Repositories\IAdminTherapistFactsRepository;
use Illuminate\Validation\ValidationException;

/**
 * Entry point for the Admin Analytics page and export: builds the shared
 * period and serves each page section (cached per section and period).
 */
final class AdminAnalyticsService
{
    /** Page sections in render order. Each loads with its own deferred call. */
    public const array SECTIONS = [
        'kpi_primary', 'revenue', 'kpi_secondary', 'growth', 'engagement', 'therapist_usage', 'sessions', 'sessions_heatmap', 'distributions', 'usage', 'top', 'attention',
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $rosters = [];

    public function __construct(
        private readonly IAdminAnalyticsRepository $repository,
        private readonly IAdminTherapistFactsRepository $facts,
        private readonly IAdminTherapistAnalyticsRepository $therapists,
        private readonly AnalyticsPeriodResolver $periodResolver,
        private readonly AdminAnalyticsSectionCache $cache,
        private readonly AdminOverviewAnalyticsService $overview,
        private readonly AdminPatientAnalyticsService $patients,
        private readonly AdminSubscriptionAnalyticsService $subscriptions,
        private readonly AdminTherapistAnalyticsService $therapistCharts,
        private readonly AdminSessionAnalyticsService $sessions,
        private readonly AdminMessagingAnalyticsService $messaging,
        private readonly AdminUsageAnalyticsService $usage,
        private readonly AdminRevenueAnalyticsService $revenue,
    ) {}

    /** @return array{0: int, 1: int} [fresh, stale] seconds for one section of this period. */
    public function cacheTtl(string $section, AnalyticsPeriod $period): array
    {
        return $this->cache->ttl($section, $period);
    }

    public function isPastPeriod(AnalyticsPeriod $period): bool
    {
        return $this->cache->isPast($period);
    }

    public function buildFilter(
        string $preset,
        string $dateFrom = '',
        string $dateTo = '',
        bool $compare = true,
        ?int $planId = null,
        ?int $therapistId = null,
    ): AnalyticsPeriod {
        $period = $this->periodResolver->resolve(
            $preset,
            $dateFrom,
            $dateTo,
            AnalyticsPeriodResolver::TRAILING_PRESETS,
            $compare,
            $planId,
            $therapistId,
        );

        if ($planId !== null && ! $this->facts->planExists($planId)) {
            throw ValidationException::withMessages(['planId' => 'Choose a valid current plan.']);
        }

        if ($therapistId !== null && ! $this->facts->therapistExists($therapistId)) {
            throw ValidationException::withMessages(['therapistId' => 'Choose a valid therapist.']);
        }

        return $period;
    }

    /** @return array{plans: list<array{id:int,name:string}>, therapists: list<array{id:int,name:string}>} */
    public function getFilterOptions(): array
    {
        return $this->cache->rememberOptions(fn (): array => $this->repository->filterOptions());
    }

    /**
     * One page section: ['view' => payload for the page, 'export' => CSV blocks].
     *
     * @return array{view: array<string, mixed>, export: list<array<string, mixed>>}
     */
    public function section(string $key, AnalyticsPeriod $period): array
    {
        if (! in_array($key, self::SECTIONS, true)) {
            throw new \InvalidArgumentException("Unknown analytics section [{$key}].");
        }

        return $this->cache->remember($key, $period, fn (): array => $this->build($key, $period));
    }

    /** @return list<array<string, mixed>> Every chart and KPI block, for the CSV export. */
    public function exportBlocks(AnalyticsPeriod $period): array
    {
        $blocks = [];

        foreach (self::SECTIONS as $key) {
            foreach ($this->section($key, $period)['export'] as $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    private function build(string $key, AnalyticsPeriod $period): array
    {
        return match ($key) {
            'kpi_primary' => $this->overview->primaryRow($period, $this->roster($period)),
            'revenue' => $this->revenue->overview($period),
            'kpi_secondary' => $this->overview->secondaryRow($period, $this->roster($period)),
            'growth' => $this->growth($period),
            'engagement' => $this->therapistCharts->engagement($period, $this->roster($period)),
            'therapist_usage' => $this->usage->overview($period, $this->roster($period)),
            'sessions' => $this->sessions->overview($period),
            'sessions_heatmap' => $this->sessions->heatmapSection($period),
            'distributions' => $this->therapistCharts->distributions($period, $this->roster($period)),
            'usage' => $this->messaging->usage($period),
            'top' => $this->therapistCharts->top($period, $this->roster($period)),
            'attention' => $this->therapistCharts->attention($period, $this->roster($period)),
        };
    }

    /** @return array{view: array<string, mixed>, export: list<array<string, mixed>>} */
    private function growth(AnalyticsPeriod $period): array
    {
        $growth = $this->patients->growth($period);
        $status = $this->subscriptions->statusChart($period, $this->roster($period));

        $growth['view']['status'] = $status;
        $growth['export'][] = [
            'title' => 'Subscription status',
            'header' => ['Status', 'Therapists', 'Share'],
            'rows' => array_map(static fn (array $slice): array => [$slice['label'], $slice['value'], $slice['percent'].'%'], $status['slices']),
        ];

        return $growth;
    }

    /** @return list<array<string, mixed>> */
    private function roster(AnalyticsPeriod $period): array
    {
        return $this->rosters[$period->fingerprint()] ??= $this->therapists->roster($period);
    }
}
