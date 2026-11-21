<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminTherapistAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /**
     * One row per therapist matching the plan/therapist filters, with every
     * subscription flag evaluated now. Keys: user_id, profile_id, name,
     * plan_id, plan_name, sub_created_at, is_active, last_seen_at, ends_at, profile_created_at, claimed,
     * has_real_payment, and the booleans subscribed, trial, paying,
     * complimentary, in_grace, expiring_7, expiring_8_30, expiring_30.
     *
     * @return list<array<string, mixed>>
     */
    public function roster(AnalyticsPeriod $period): array
    {
        $query = $this->facts->scopeState($this->facts->stateQuery(), $period)
            ->select([
                'users.id as user_id',
                'therapist_profiles.id as profile_id',
                'users.last_seen_at',
                'therapist_profiles.subscription_ends_at as ends_at',
                'therapist_profiles.created_at as profile_created_at',
                'ps.plan_id',
                'ps.created_at as sub_created_at',
                'users.is_active',
                'sp.name as plan_name',
            ])
            ->selectRaw("TRIM(CONCAT(users.first_name, ' ', users.last_name)) AS name")
            // account_claimed_at is stamped on first login only since it was added; a therapist seen earlier has claimed too.
            ->selectRaw('(users.account_claimed_at IS NOT NULL OR users.last_seen_at IS NOT NULL) AS claimed')
            ->selectRaw('(rp.subscription_id IS NOT NULL) AS has_real_payment');

        foreach ($this->facts->flags($period->now) as $name => $sql) {
            $query->selectRaw("({$sql}) AS {$name}");
        }

        return $query->get()->map(static function (object $row): array {
            $data = (array) $row;

            foreach (['is_active', 'claimed', 'has_real_payment', 'subscribed', 'trial', 'paying', 'complimentary', 'in_grace', 'expiring_7', 'expiring_8_30', 'expiring_30'] as $flag) {
                $data[$flag] = (bool) ($data[$flag] ?? false);
            }

            $data['user_id'] = (int) $data['user_id'];
            $data['profile_id'] = (int) $data['profile_id'];
            $data['plan_id'] = $data['plan_id'] !== null ? (int) $data['plan_id'] : null;

            return $data;
        })->all();
    }

    /** @return Collection<int, object{bucket_key: string, aggregate: int}> */
    public function newTherapistsSeries(AnalyticsPeriod $period): Collection
    {
        return $this->createdProfiles($period)
            ->where('therapist_profiles.created_at', '>=', $period->storageFrom())
            ->where('therapist_profiles.created_at', '<', $period->storageTo())
            ->selectRaw(AnalyticsBuckets::keySql($period, 'therapist_profiles.created_at').' AS bucket_key')
            ->selectRaw('COUNT(*) AS aggregate')
            ->groupBy('bucket_key')
            ->get();
    }

    public function newTherapistsCount(AnalyticsPeriod $period, bool $previous = false): int
    {
        return (int) $this->createdProfiles($period)
            ->where('therapist_profiles.created_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('therapist_profiles.created_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo())
            ->count();
    }

    /** Therapist profiles created before the period start. */
    public function therapistBaseline(AnalyticsPeriod $period): int
    {
        return (int) $this->createdProfiles($period)
            ->where('therapist_profiles.created_at', '<', $period->storageFrom())
            ->count();
    }

    /**
     * Leads created in the period. An imported lead (import_batch set) counts only once someone
     * has contacted it (last_contacted_at set), so a weekly file does not inflate the funnel.
     * Leads added by hand always count.
     */
    public function leadsCreated(AnalyticsPeriod $period): int
    {
        return (int) DB::table('therapist_leads')
            ->where('created_at', '>=', $period->storageFrom())
            ->where('created_at', '<', $period->storageTo())
            ->where(function (Builder $query): void {
                $query->whereNull('import_batch')->orWhereNotNull('last_contacted_at');
            })
            ->count();
    }

    /** @return Collection<int, object{bucket_key: string, aggregate: int}> distinct active therapists per ISO week */
    public function weeklyActiveSeries(AnalyticsPeriod $period): Collection
    {
        $query = DB::table('user_daily_activity')
            ->where('activity_date', '>=', $period->dateFrom())
            ->where('activity_date', '<', $period->effectiveDateTo());
        $this->facts->scopeOwnedFact($query, 'user_daily_activity.user_id', $period);

        return $query
            ->selectRaw("TO_CHAR(DATE_TRUNC('week', activity_date), 'YYYY-MM-DD') AS bucket_key")
            ->selectRaw('COUNT(DISTINCT user_id) AS aggregate')
            ->groupBy('bucket_key')
            ->get();
    }

    /** Distinct therapists active on [dateFrom, dateTo). */
    public function distinctActiveBetween(string $dateFrom, string $dateTo, AnalyticsPeriod $period): int
    {
        $query = DB::table('user_daily_activity')
            ->where('activity_date', '>=', $dateFrom)
            ->where('activity_date', '<', $dateTo);
        $this->facts->scopeOwnedFact($query, 'user_daily_activity.user_id', $period);

        return (int) $query->distinct()->count('user_id');
    }

    /** First day user_daily_activity has data, or null. */
    public function activityTrackingStartedOn(): ?string
    {
        $date = DB::table('user_daily_activity')->min('activity_date');

        return $date !== null ? CarbonImmutable::parse((string) $date)->toDateString() : null;
    }

    /** @return array<int, int> therapist user id => active days inside the period */
    public function activeDaysByTherapist(AnalyticsPeriod $period): array
    {
        $query = DB::table('user_daily_activity')
            ->where('activity_date', '>=', $period->dateFrom())
            ->where('activity_date', '<', $period->effectiveDateTo());
        $this->facts->scopeOwnedFact($query, 'user_daily_activity.user_id', $period);

        return $query->groupBy('user_id')
            ->selectRaw('user_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'user_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function createdProfiles(AnalyticsPeriod $period): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('therapist_profiles')
            ->join('users', 'users.id', '=', 'therapist_profiles.user_id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at');

        return $this->facts->scopeOwnedFact($query, 'therapist_profiles.user_id', $period);
    }
}
