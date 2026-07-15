<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Services;

use App\Domains\AdminAnalytics\DTO\AdminAnalyticsFilterData;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsSummaryDTO;
use App\Domains\AdminAnalytics\DTO\GrowthSeriesDTO;
use App\Domains\AdminAnalytics\DTO\RevenueAvailabilityDTO;
use App\Domains\AdminAnalytics\DTO\SubscriptionBreakdownDTO;
use App\Domains\AdminAnalytics\DTO\TherapistLimitRowDTO;

interface IAdminAnalyticsService
{
    public function cacheTtlSeconds(): int;

    public function buildFilter(string $period, string $dateFrom, string $dateTo): AdminAnalyticsFilterData;

    public function getSummary(AdminAnalyticsFilterData $filter): AdminAnalyticsSummaryDTO;

    public function getTherapistGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO;

    public function getPatientGrowth(AdminAnalyticsFilterData $filter): GrowthSeriesDTO;

    public function getSubscriptionBreakdown(): SubscriptionBreakdownDTO;

    public function getRevenueAvailability(): RevenueAvailabilityDTO;

    /**
     * @return list<TherapistLimitRowDTO>
     */
    public function getTherapistLimits(int $limit = 10): array;

    /**
     * @return array{total_used_bytes: int, at_limit_count: int, near_limit_count: int, total_therapists: int}
     */
    public function getStorageOverview(): array;
}
