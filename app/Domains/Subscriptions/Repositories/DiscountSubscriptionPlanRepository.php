<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\IDiscountSubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DiscountSubscriptionPlanRepository implements IDiscountSubscriptionPlanRepository
{
    public function create(array $data): DiscountSubscriptionPlan
    {
        return DiscountSubscriptionPlan::query()->create($data);
    }

    public function findById(int $id): DiscountSubscriptionPlan
    {
        return DiscountSubscriptionPlan::query()->findOrFail($id);
    }

    public function update(DiscountSubscriptionPlan $discount, array $data): DiscountSubscriptionPlan
    {
        $discount->update($data);

        return $discount->fresh();
    }

    public function listForPlan(int $planId, array $filters): Collection
    {
        return $this->filteredForPlanQuery($planId, $filters)->get();
    }

    public function paginateForPlan(int $planId, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->filteredForPlanQuery($planId, $filters)->paginate($perPage);
    }

    /**
     * @param  array{type?: string, status?: string}  $filters
     * @return Builder<DiscountSubscriptionPlan>
     */
    private function filteredForPlanQuery(int $planId, array $filters): Builder
    {
        $query = DiscountSubscriptionPlan::query()
            ->where('subscription_plan_id', $planId)
            ->orderByDesc('id');

        $type = $filters['type'] ?? 'all';
        if ($type !== 'all' && $type !== '') {
            $query->where('discount_type', $type);
        }

        $status = $filters['status'] ?? 'all';
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query;
    }

    public function countForPlan(int $planId): int
    {
        return DiscountSubscriptionPlan::query()
            ->where('subscription_plan_id', $planId)
            ->count();
    }

    public function hasActiveDiscount(int $planId, ?int $exceptId = null): bool
    {
        return DiscountSubscriptionPlan::query()
            ->where('subscription_plan_id', $planId)
            ->where('is_active', true)
            ->when($exceptId !== null, static fn ($query) => $query->where('id', '!=', $exceptId))
            ->exists();
    }

    public function findActiveForPlan(int $planId): ?DiscountSubscriptionPlan
    {
        return DiscountSubscriptionPlan::query()
            ->where('subscription_plan_id', $planId)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', now()->toDateString());
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<int>  $planIds
     * @return array<int, DiscountSubscriptionPlan>  keyed by subscription_plan_id
     */
    public function findActiveForPlanIds(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        return DiscountSubscriptionPlan::query()
            ->whereIn('subscription_plan_id', $planIds)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', now()->toDateString());
            })
            ->orderByDesc('id')
            ->get()
            ->groupBy('subscription_plan_id')
            ->map(fn ($items) => $items->first())
            ->all();
    }

    public function deleteAllForPlan(int $planId): void
    {
        DiscountSubscriptionPlan::query()
            ->where('subscription_plan_id', $planId)
            ->delete();
    }
}
