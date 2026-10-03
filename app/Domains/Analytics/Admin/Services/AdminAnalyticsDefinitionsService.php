<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Services;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The single source of truth for Admin Analytics product definitions. */
final class AdminAnalyticsDefinitionsService
{
    public const string PLATFORM_TIMEZONE = 'Asia/Beirut';

    public const int INACTIVE_TRIAL_DAYS = 7;

    public const string REMINDER_RATE_LABEL = 'Send success rate';

    public const string REMINDER_RATE_TOOLTIP = 'Accepted by WhatsApp provider. Does not confirm the patient received it.';

    public function effectiveSubscriptions(): Builder
    {
        return DB::table('subscriptions as effective_subscription_source')
            ->select([
                'effective_subscription_source.id',
                'effective_subscription_source.therapist_id',
                'effective_subscription_source.plan_id',
                'effective_subscription_source.status',
                'effective_subscription_source.created_at',
            ])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY effective_subscription_source.therapist_id ORDER BY effective_subscription_source.created_at DESC, effective_subscription_source.id DESC) AS analytics_rank');
    }

    public function therapistFacts(): Builder
    {
        $effective = DB::query()
            ->fromSub($this->effectiveSubscriptions(), 'ranked_subscriptions')
            ->where('analytics_rank', 1);

        $demoSubscriptions = DB::table('payments')
            ->select('subscription_id')
            ->where('payment_provider', 'demo')
            ->distinct();

        return DB::table('users')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->joinSub($effective, 'effective_subscriptions', 'effective_subscriptions.therapist_id', '=', 'users.id')
            ->join('subscription_plans', 'subscription_plans.id', '=', 'effective_subscriptions.plan_id')
            ->leftJoinSub($demoSubscriptions, 'demo_subscriptions', 'demo_subscriptions.subscription_id', '=', 'effective_subscriptions.id')
            ->where('users.role', 'therapist')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->where('effective_subscriptions.status', 'active')
            ->whereNotNull('therapist_profiles.subscription_ends_at')
            ->where('therapist_profiles.subscription_ends_at', '>', now())
            ->select([
                'users.id as therapist_id',
                'users.first_name',
                'users.last_name',
                'users.last_login_at',
                'therapist_profiles.id as therapist_profile_id',
                'therapist_profiles.subscription_ends_at',
                'therapist_profiles.max_storage',
                'effective_subscriptions.id as subscription_id',
                'effective_subscriptions.plan_id',
                'subscription_plans.name as plan_name',
                'subscription_plans.is_free_trial',
                'demo_subscriptions.subscription_id as demo_subscription_id',
            ]);
    }

    public function activeTherapists(?int $planId = null, ?int $therapistId = null): Builder
    {
        return $this->applyCurrentFilters($this->therapistFacts(), $planId, $therapistId);
    }

    public function payingTherapists(?int $planId = null, ?int $therapistId = null): Builder
    {
        return $this->activeTherapists($planId, $therapistId)
            ->where('subscription_plans.is_free_trial', false)
            ->whereNull('demo_subscriptions.subscription_id');
    }

    public function trialTherapists(?int $planId = null, ?int $therapistId = null): Builder
    {
        return $this->activeTherapists($planId, $therapistId)
            ->where('subscription_plans.is_free_trial', true);
    }

    public function inactiveTrials(?int $planId = null, ?int $therapistId = null): Builder
    {
        return $this->trialTherapists($planId, $therapistId)
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('users.last_login_at')
                ->orWhere('users.last_login_at', '<', now()->subDays(self::INACTIVE_TRIAL_DAYS)));
    }

    public function scopeOwnedFact(Builder $query, string $therapistColumn, AdminAnalyticsFilterData $filter): Builder
    {
        if ($filter->therapistId !== null) {
            $query->where($therapistColumn, $filter->therapistId);
        }

        if ($filter->planId !== null) {
            $query->whereIn($therapistColumn, $this->currentPlanTherapistIds($filter->planId));
        }

        return $query;
    }

    public function currentPlanTherapistIds(int $planId): Builder
    {
        return $this->therapistFacts()
            ->where('effective_subscriptions.plan_id', $planId)
            ->select('users.id');
    }

    private function applyCurrentFilters(Builder $query, ?int $planId, ?int $therapistId): Builder
    {
        return $query
            ->when($planId !== null, static fn (Builder $builder): Builder => $builder->where('effective_subscriptions.plan_id', $planId))
            ->when($therapistId !== null, static fn (Builder $builder): Builder => $builder->where('users.id', $therapistId));
    }
}
