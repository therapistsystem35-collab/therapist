<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Services;

use App\Domains\AdminAnalytics\DTO\AdminAnalyticsFilterData;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsSummaryDTO;
use App\Domains\AdminAnalytics\DTO\GrowthPointDTO;
use App\Domains\AdminAnalytics\DTO\GrowthSeriesDTO;
use App\Domains\AdminAnalytics\DTO\RevenueAvailabilityDTO;
use App\Domains\AdminAnalytics\DTO\SubscriptionBreakdownDTO;
use App\Domains\AdminAnalytics\DTO\TherapistLimitRowDTO;
use App\Domains\AdminAnalytics\Interface\Repositories\IPatientGrowthRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ISubscriptionOverviewRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistGrowthRepository;
use App\Domains\AdminAnalytics\Interface\Repositories\ITherapistLimitsRepository;
use App\Domains\AdminAnalytics\Interface\Services\IAdminAnalyticsService;
use App\Domains\AdminAnalytics\Support\AdminAnalyticsDateRangeResolver;
use App\Domains\Storage\Interface\Services\IStorageService;
use Carbon\Carbon;

final class AdminAnalyticsService implements IAdminAnalyticsService
{
    public const string CACHE_PREFIX = 'admin:analytics';

    public const int CACHE_TTL_SECONDS = 120;

    private const int MIN_PAID_PAYMENTS_FOR_REVENUE = 5;

    public function __construct(
        private readonly ITherapistGrowthRepository $therapistGrowthRepository,
        private readonly IPatientGrowthRepository $patientGrowthRepository,
        private readonly ISubscriptionOverviewRepository $subscriptionOverviewRepository,
        private readonly ITherapistLimitsRepository $therapistLimitsRepository,
        private readonly IStorageService $storageService,
        private readonly AdminAnalyticsDateRangeResolver $dateRangeResolver,
    ) {}

    public function cacheTtlSeconds(): int
    {
        return self::CACHE_TTL_SECONDS;
    }

    public function buildFilter(string $period, string $dateFrom, string $dateTo): AdminAnalyticsFilterData
    {
        [$from, $to] = $this->dateRangeResolver->resolve($period, $dateFrom, $dateTo);

        return new AdminAnalyticsFilterData($from, $to);
    }

    public function getSummary(AdminAnalyticsFilterData $filter): AdminAnalyticsSummaryDTO
    {
        return cache()->remember(
            $this->cacheKey('summary', $filter),
            self::CACHE_TTL_SECONDS,
            fn (): AdminAnalyticsSummaryDTO => $this->buildSummary($filter),
        );
    }

    public function getTherapistGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO
    {
        return cache()->remember(
            $this->cacheKey('growth:therapists', $filter),
            self::CACHE_TTL_SECONDS,
            fn (): GrowthSeriesDTO => $this->buildTherapistGrowth($filter),
        );
    }

    public function getPatientGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO
    {
        return cache()->remember(
            $this->cacheKey('growth:patients', $filter),
            self::CACHE_TTL_SECONDS,
            fn (): GrowthSeriesDTO => $this->buildPatientGrowth($filter),
        );
    }

    public function getSubscriptionBreakdown(): SubscriptionBreakdownDTO
    {
        return cache()->remember(
            self::CACHE_PREFIX.':subscriptions',
            self::CACHE_TTL_SECONDS,
            fn (): SubscriptionBreakdownDTO => $this->buildSubscriptionBreakdown(),
        );
    }

    public function getRevenueAvailability(): RevenueAvailabilityDTO
    {
        return cache()->remember(
            self::CACHE_PREFIX.':revenue:availability',
            self::CACHE_TTL_SECONDS,
            fn (): RevenueAvailabilityDTO => $this->buildRevenueAvailability(),
        );
    }

    public function getTherapistLimits(int $limit = 10): array
    {
        return cache()->remember(
            self::CACHE_PREFIX.':limits:'.$limit,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->therapistLimitsRepository->listNearLimits($limit),
        );
    }

    public function getStorageOverview(): array
    {
        return $this->storageService->getSystemStats();
    }

    private function buildSummary(AdminAnalyticsFilterData $filter): AdminAnalyticsSummaryDTO
    {
        [$previousFrom, $previousTo] = $this->previousPeriod($filter->from, $filter->to);

        $newTherapists = $this->therapistGrowthRepository->countNewInRange($filter->from, $filter->to);
        $previousTherapists = $this->therapistGrowthRepository->countNewInRange($previousFrom, $previousTo);
        $therapistTrend = $this->countTrendDelta($newTherapists, $previousTherapists);

        $newPatients = $this->patientGrowthRepository->countNewInRange($filter->from, $filter->to);
        $previousPatients = $this->patientGrowthRepository->countNewInRange($previousFrom, $previousTo);
        $patientTrend = $this->countTrendDelta($newPatients, $previousPatients);

        $storage = $this->storageService->getSystemStats();

        return new AdminAnalyticsSummaryDTO(
            totalTherapists: $this->therapistGrowthRepository->countTotal(),
            activeTherapists: $this->therapistGrowthRepository->countActive(),
            newTherapists: $newTherapists,
            newTherapistsTrend: $therapistTrend['label'],
            newTherapistsTrendUp: $therapistTrend['positive'],
            totalPatients: $this->patientGrowthRepository->countTotal(),
            newPatients: $newPatients,
            newPatientsTrend: $patientTrend['label'],
            newPatientsTrendUp: $patientTrend['positive'],
            subscriptionsExpiringSoon: $this->therapistGrowthRepository->countExpiringSoon(),
            storageAtLimit: (int) $storage['at_limit_count'],
            storageNearLimit: (int) $storage['near_limit_count'],
        );
    }

    private function buildTherapistGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO
    {
        return $this->buildGrowthSeries(
            $this->therapistGrowthRepository->getGrowthBuckets(
                $filter->from,
                $filter->to,
                $this->shouldGroupByDay($filter),
            ),
        );
    }

    private function buildPatientGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO
    {
        return $this->buildGrowthSeries(
            $this->patientGrowthRepository->getGrowthBuckets(
                $filter->from,
                $filter->to,
                $this->shouldGroupByDay($filter),
            ),
        );
    }

    /**
     * @param  list<array{bucket_key: string, label: string, count: int}>  $buckets
     */
    private function buildGrowthSeries(array $buckets): GrowthSeriesDTO
    {
        $hasData = collect($buckets)->contains(
            static fn (array $bucket): bool => $bucket['count'] > 0,
        );

        $points = array_map(
            static fn (array $bucket): GrowthPointDTO => new GrowthPointDTO(
                label: $bucket['label'],
                bucketKey: $bucket['bucket_key'],
                count: $bucket['count'],
            ),
            $buckets,
        );

        return new GrowthSeriesDTO($hasData, $points);
    }

    private function buildSubscriptionBreakdown(): SubscriptionBreakdownDTO
    {
        $statusRows = $this->subscriptionOverviewRepository->countByStatus();
        $planRows = $this->subscriptionOverviewRepository->countByPlan();

        $statusSegments = array_map(
            static fn (array $row): array => [
                'label' => ucfirst($row['status']),
                'count' => $row['count'],
                'color' => match ($row['status']) {
                    'active' => '#4CAF93',
                    'expired' => '#DC2626',
                    'cancelled' => '#6B7280',
                    default => '#3E6AB3',
                },
            ],
            $statusRows,
        );

        $planSegments = array_map(
            static fn (array $row): array => [
                'label' => $row['plan_name'],
                'count' => $row['count'],
            ],
            $planRows,
        );

        $hasData = array_sum(array_column($statusSegments, 'count')) > 0;

        return new SubscriptionBreakdownDTO($hasData, $statusSegments, $planSegments);
    }

    private function buildRevenueAvailability(): RevenueAvailabilityDTO
    {
        $paidCount = $this->subscriptionOverviewRepository->countPaidPayments();
        $hasSufficientData = $paidCount >= self::MIN_PAID_PAYMENTS_FOR_REVENUE;

        return new RevenueAvailabilityDTO(
            hasSufficientData: $hasSufficientData,
            paidPaymentCount: $paidCount,
            message: $hasSufficientData
                ? ''
                : 'Revenue analytics will populate once the Billing module has enough payment history. Currently '.$paidCount.' paid payment(s) on record — at least '.self::MIN_PAID_PAYMENTS_FOR_REVENUE.' required.',
        );
    }

    private function shouldGroupByDay(AdminAnalyticsFilterData $filter): bool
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
            'label' => "{$sign}{$delta} vs prior period",
            'positive' => $delta > 0,
        ];
    }

    private function cacheKey(string $segment, AdminAnalyticsFilterData $filter): string
    {
        return sprintf(
            '%s:%s:%s:%s',
            self::CACHE_PREFIX,
            $segment,
            $filter->from->toDateString(),
            $filter->to->toDateString(),
        );
    }
}
