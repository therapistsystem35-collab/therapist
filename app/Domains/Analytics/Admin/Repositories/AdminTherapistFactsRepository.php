<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one place that turns the product definitions into SQL. One row per
 * therapist user, with the subscription and plan facts needed by every metric.
 */
final class AdminTherapistFactsRepository
{
    /**
     * Base query: users (therapists, not deleted) joined to profile, latest
     * subscription (`es`), latest plan-bearing subscription (`ps`), its plan
     * (`sp`) and its real (paid, non-demo) payments (`rp`).
     */
    public function stateQuery(): Builder
    {
        $overall = DB::query()
            ->fromSub($this->rankedSubscriptions(planBearingOnly: false), 'ranked_overall')
            ->where('analytics_rank', 1);

        $planBearing = DB::query()
            ->fromSub($this->rankedSubscriptions(planBearingOnly: true), 'ranked_plan')
            ->where('analytics_rank', 1);

        $realPayments = DB::table('payments')
            ->select('subscription_id')
            ->where('status', 'paid')
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('payment_provider')
                ->orWhere('payment_provider', '!=', Rules::DEMO_PAYMENT_PROVIDER))
            ->distinct();

        return DB::table('users')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->leftJoinSub($overall, 'es', 'es.therapist_id', '=', 'users.id')
            ->leftJoinSub($planBearing, 'ps', 'ps.therapist_id', '=', 'users.id')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'ps.plan_id')
            ->leftJoinSub($realPayments, 'rp', 'rp.subscription_id', '=', 'ps.id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at');
    }

    /**
     * SQL boolean expressions keyed by flag name, evaluated at $asOf:
     * subscribed, trial, paying, complimentary, in_grace, expiring_7, expiring_8_30, expiring_30.
     *
     * @return array<string, string>
     */
    public function flags(CarbonImmutable $asOf): array
    {
        $now = $this->literal($asOf);
        $in7 = $this->literal($asOf->addDays(Rules::EXPIRING_SOON_DAYS));
        $in30 = $this->literal($asOf->addDays(Rules::EXPIRING_DAYS));
        $graceStart = $this->literal($asOf->subDays(Rules::GRACE_DAYS));
        $ends = 'therapist_profiles.subscription_ends_at';

        // The end date decides: a cancelled plan stays subscribed until it.
        $subscribed = "(users.is_active AND es.therapist_id IS NOT NULL AND {$ends} > {$now})";
        $trial = '(sp.is_free_trial IS TRUE)';
        $autoGrace = '(es.is_grace IS TRUE)';

        return [
            'subscribed' => $subscribed,
            'trial' => "({$subscribed} AND {$trial})",
            'paying' => "({$subscribed} AND NOT {$trial} AND rp.subscription_id IS NOT NULL AND NOT {$autoGrace})",
            'complimentary' => "({$subscribed} AND NOT {$trial} AND rp.subscription_id IS NULL AND NOT {$autoGrace})",
            'in_grace' => "(users.is_active AND (({$ends} <= {$now} AND {$ends} > {$graceStart}) OR ({$subscribed} AND {$autoGrace})))",
            'expiring_7' => "({$subscribed} AND {$ends} <= {$in7})",
            'expiring_8_30' => "({$subscribed} AND {$ends} > {$in7} AND {$ends} <= {$in30})",
            'expiring_30' => "({$subscribed} AND {$ends} <= {$in30})",
        ];
    }

    /** Applies the period's plan and therapist filters to a stateQuery() builder. */
    public function scopeState(Builder $query, AnalyticsPeriod $period): Builder
    {
        return $query
            ->when($period->planId !== null, static fn (Builder $builder): Builder => $builder->where('ps.plan_id', $period->planId))
            ->when($period->therapistId !== null, static fn (Builder $builder): Builder => $builder->where('users.id', $period->therapistId));
    }

    /** Restricts a fact query to the period's therapist and current-plan filters. */
    public function scopeOwnedFact(Builder $query, string $therapistColumn, AnalyticsPeriod $period): Builder
    {
        if ($period->therapistId !== null) {
            $query->where($therapistColumn, $period->therapistId);
        }

        if ($period->planId !== null) {
            $query->whereIn($therapistColumn, $this->currentPlanTherapistIds($period->planId));
        }

        return $query;
    }

    /** Therapist ids whose current plan is $planId (any subscription state). */
    public function currentPlanTherapistIds(int $planId): Builder
    {
        return $this->stateQuery()
            ->where('ps.plan_id', $planId)
            ->select('users.id');
    }

    /**
     * Correlated subquery (use with leftJoinLateral) giving the source
     * (therapist, system, import) of the latest "completed" transition of
     * appointment_schedules.id. appointment_schedules.status_source was
     * removed from the schema, so the status events table is the only record.
     * Appointments without an event (history starts 2026-09-27) have none.
     */
    public function completionSource(): Builder
    {
        return DB::table('appointment_status_events as completion_event')
            ->select('completion_event.source')
            ->whereColumn('completion_event.appointment_schedule_id', 'appointment_schedules.id')
            ->where('completion_event.to_status', 'completed')
            ->orderByDesc('completion_event.occurred_at')
            ->orderByDesc('completion_event.id')
            ->limit(1);
    }

    public function planExists(int $planId): bool
    {
        return DB::table('subscription_plans')->where('id', $planId)->exists();
    }

    public function therapistExists(int $therapistId): bool
    {
        return DB::table('users')
            ->where('id', $therapistId)
            ->where('role', 'therapist')
            ->whereNull('deleted_at')
            ->exists();
    }

    /** Latest subscription per therapist (optionally only plan-bearing ones), rank 1 = effective. */
    private function rankedSubscriptions(bool $planBearingOnly): Builder
    {
        return DB::table('subscriptions as source')
            ->select(['source.id', 'source.therapist_id', 'source.plan_id', 'source.status', 'source.is_grace', 'source.created_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY source.therapist_id ORDER BY source.created_at DESC, source.id DESC) AS analytics_rank')
            ->when($planBearingOnly, static fn (Builder $query): Builder => $query->whereNotNull('source.plan_id'));
    }

    /** Timestamp literal in the storage zone (wall-clock, matching timestamp without time zone). */
    private function literal(CarbonImmutable $instant): string
    {
        $value = $instant->setTimezone((string) config('app.timezone'))->format('Y-m-d H:i:s');

        return "'".$value."'::timestamp";
    }
}
