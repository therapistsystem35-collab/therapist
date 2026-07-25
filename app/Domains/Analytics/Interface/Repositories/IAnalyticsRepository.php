<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Interface\Repositories;

use Carbon\Carbon;

interface IAnalyticsRepository
{
    public static function inactivePatientsCacheKey(int $therapistId): string;

    public static function cacheVersionKey(int $therapistId): string;

    public static function metricCacheKey(int $therapistId, string $metric, Carbon $from, Carbon $to): string;

    public static function bustAnalyticsCache(int $therapistId): void;

    /**
     * @return array{
     *     sessions_completed: int,
     *     new_patients: int,
     *     active_patients: int,
     *     sessions_in_period: int,
     * }
     */
    public function getStatCards(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{
     *     sessions_completed: int,
     *     new_patients: int,
     *     active_patients: int,
     *     sessions_in_period: int,
     * }
     */
    public function getPreviousPeriodStats(int $therapistId, Carbon $prevFrom, Carbon $prevTo): array;

    /**
     * @return list<array{month_key: string, month: string, completed: int, cancelled: int, noshow: int}>
     */
    public function getSessionsOverTime(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{
     *     labels: list<string>,
     *     booked: list<int>,
     *     completed: list<int>,
     * }
     */
    public function getBookedVsCompleted(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{completed: int, cancelled: int, noshow: int, scheduled: int}
     */
    public function getAppointmentStatusBreakdown(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{
     *     labels: list<string>,
     *     opened: list<int>,
     *     closed: list<int>,
     * }
     */
    public function getCasesOpenedVsClosed(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return list<array{hour: int, count: int}>
     */
    public function getPeakHours(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return list<array{body_area: string, count: int}>
     */
    public function getBodyAreas(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return list<array{severity: string, count: int}>
     */
    public function getCaseSeverity(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{
     *     average: float,
     *     monthly: list<array{month_key: string, month: string, avg: float}>
     * }
     */
    public function getAvgSessionsPerCase(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return array{
     *     closed_this_period: int,
     *     total_active: int,
     *     caseload_in_period: int,
     *     previous_closed: int,
     * }
     */
    public function getCaseCompletionRate(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return list<array{dow: int, count: int}>
     */
    public function getBusiestDays(int $therapistId, Carbon $from, Carbon $to): array;

    /**
     * @return list<array{
     *     patient_id: int,
     *     full_name: string,
     *     initials: string,
     *     file_no: string|null,
     *     phone: string|null,
     *     last_session_date: string|null,
     *     days_inactive: int,
     *     open_cases_count: int,
     * }>
     */
    public function getInactivePatients(int $therapistId): array;

    /**
     * @return list<array{
     *     patient_id: int,
     *     full_name: string,
     *     initials: string,
     *     file_no: string|null,
     *     phone: string|null,
     *     last_session_date: string|null,
     *     days_inactive: int,
     *     open_cases_count: int,
     * }>
     */
    public function getInactivePatientsForExport(int $therapistId): array;
}
