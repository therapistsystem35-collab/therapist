<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Interface\Services;

use App\Domains\Analytics\DTO\AnalyticsFilterData;

interface IAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function getStatCards(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getSessionsOverTime(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getBookedVsCompleted(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getAppointmentStatusBreakdown(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getCasesOpenedVsClosed(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getPeakHours(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getBodyAreas(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getCaseSeverity(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getAvgSessionsPerCase(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getCaseCompletionRate(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getBusiestDays(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getInactivePatients(AnalyticsFilterData $filter): array;

    /**
     * @return array<string, mixed>
     */
    public function getKeyInsight(AnalyticsFilterData $filter): array;
}
