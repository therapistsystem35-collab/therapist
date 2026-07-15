<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Repositories;

use App\Domains\AdminAnalytics\Interface\Repositories\ISubscriptionOverviewRepository;
use App\Domains\Subscriptions\Enums\PaymentStatus;
use Illuminate\Support\Facades\DB;

final class SubscriptionOverviewRepository implements ISubscriptionOverviewRepository
{
    public function countByStatus(): array
    {
        return DB::table('subscriptions')
            ->select('status')
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('status')
            ->orderByDesc('count')
            ->get()
            ->map(static fn (object $row): array => [
                'status' => (string) $row->status,
                'count' => (int) $row->count,
            ])
            ->all();
    }

    public function countByPlan(): array
    {
        return DB::table('subscriptions')
            ->leftJoin('subscription_plans', 'subscription_plans.id', '=', 'subscriptions.plan_id')
            ->selectRaw("COALESCE(subscription_plans.name, 'Unassigned') AS plan_name")
            ->selectRaw('COUNT(*) AS count')
            ->groupBy('subscription_plans.name')
            ->orderByDesc('count')
            ->get()
            ->map(static fn (object $row): array => [
                'plan_name' => (string) $row->plan_name,
                'count' => (int) $row->count,
            ])
            ->all();
    }

    public function countPaidPayments(): int
    {
        return (int) DB::table('payments')
            ->where('status', PaymentStatus::Paid->value)
            ->count();
    }
}
