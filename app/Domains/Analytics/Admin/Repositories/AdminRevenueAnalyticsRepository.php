<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Domains\Analytics\Admin\Support\AdminAnalyticsDefinitions as Rules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminRevenueAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /**
     * Every subscription of a non-deleted therapist, oldest first per therapist,
     * scoped by the period's plan and therapist filters. Timestamps are stored
     * wall-clock strings; `paid_currency` is null when the subscription has no
     * real (non-demo) paid payment.
     *
     * @return list<array{
     *     id: int, therapist_id: int, plan_id: int|null, plan_name: string|null, is_free_trial: bool,
     *     duration: int|null, duration_days: int|null, total_price: float, status: string,
     *     created_at: string, cancelled_at: string|null, updated_at: string|null,
     *     profile_ends_at: string|null, paid_currency: string|null
     * }>
     */
    public function subscriptionHistory(AnalyticsPeriod $period): array
    {
        // Same demo exclusion as the paying definition (AdminTherapistFactsRepository::stateQuery).
        $realPayments = DB::table('payments')
            ->select('subscription_id')
            ->selectRaw('MIN(UPPER(currency)) AS paid_currency')
            ->where('status', 'paid')
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('payment_provider')
                ->orWhere('payment_provider', '!=', Rules::DEMO_PAYMENT_PROVIDER))
            ->groupBy('subscription_id');

        $query = DB::table('subscriptions')
            ->join('users', 'users.id', '=', 'subscriptions.therapist_id')
            ->join('therapist_profiles', 'therapist_profiles.user_id', '=', 'users.id')
            ->leftJoin('subscription_plans as sp', 'sp.id', '=', 'subscriptions.plan_id')
            ->leftJoinSub($realPayments, 'rp', 'rp.subscription_id', '=', 'subscriptions.id')
            ->where('users.role', 'therapist')
            ->whereNull('users.deleted_at')
            ->orderBy('subscriptions.therapist_id')
            ->orderBy('subscriptions.created_at')
            ->orderBy('subscriptions.id')
            ->select([
                'subscriptions.id', 'subscriptions.therapist_id', 'subscriptions.plan_id', 'subscriptions.duration',
                'subscriptions.total_price', 'subscriptions.status', 'subscriptions.created_at', 'subscriptions.cancelled_at',
                'subscriptions.updated_at', 'sp.name as plan_name', 'sp.is_free_trial', 'sp.duration_days',
                'therapist_profiles.subscription_ends_at as profile_ends_at', 'rp.paid_currency',
            ]);

        return $this->facts->scopeOwnedFact($query, 'subscriptions.therapist_id', $period)
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'therapist_id' => (int) $row->therapist_id,
                'plan_id' => $row->plan_id !== null ? (int) $row->plan_id : null,
                'plan_name' => $row->plan_name,
                'is_free_trial' => (bool) $row->is_free_trial,
                'duration' => $row->duration !== null ? (int) $row->duration : null,
                'duration_days' => $row->duration_days !== null ? (int) $row->duration_days : null,
                'total_price' => (float) $row->total_price,
                'status' => (string) $row->status,
                'created_at' => (string) $row->created_at,
                'cancelled_at' => $row->cancelled_at,
                'updated_at' => $row->updated_at,
                'profile_ends_at' => $row->profile_ends_at,
                'paid_currency' => $row->paid_currency,
            ])
            ->all();
    }
}
