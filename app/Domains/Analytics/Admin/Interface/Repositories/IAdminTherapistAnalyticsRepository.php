<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Support\Collection;

interface IAdminTherapistAnalyticsRepository
{
    /**
     * One row per therapist matching the plan/therapist filters, with every
     * subscription flag evaluated now. Keys: user_id, profile_id, name,
     * plan_id, plan_name, sub_created_at, is_active, last_seen_at, ends_at, profile_created_at, claimed,
     * has_real_payment, and the booleans subscribed, trial, paying,
     * complimentary, in_grace, expiring_7, expiring_8_30, expiring_30.
     *
     * @return list<array<string, mixed>>
     */
    public function roster(AnalyticsPeriod $period): array;

    /** @return Collection<int, object{bucket_key: string, aggregate: int}> */
    public function newTherapistsSeries(AnalyticsPeriod $period): Collection;

    public function newTherapistsCount(AnalyticsPeriod $period, bool $previous = false): int;

    /** Therapist profiles created before the period start. */
    public function therapistBaseline(AnalyticsPeriod $period): int;

    /** Leads created inside the period. */
    public function leadsCreated(AnalyticsPeriod $period): int;

    /** @return Collection<int, object{bucket_key: string, aggregate: int}> distinct active therapists per ISO week */
    public function weeklyActiveSeries(AnalyticsPeriod $period): Collection;

    /** Distinct therapists active on [dateFrom, dateTo). */
    public function distinctActiveBetween(string $dateFrom, string $dateTo, AnalyticsPeriod $period): int;

    /** First day user_daily_activity has data, or null. */
    public function activityTrackingStartedOn(): ?string;

    /** @return array<int, int> therapist user id => active days inside the period */
    public function activeDaysByTherapist(AnalyticsPeriod $period): array;
}
