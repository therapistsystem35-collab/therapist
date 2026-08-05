<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface IDiscountSubscriptionPlanRepository
{
    public function create(array $data): DiscountSubscriptionPlan;

    public function findById(int $id): DiscountSubscriptionPlan;

    public function update(DiscountSubscriptionPlan $discount, array $data): DiscountSubscriptionPlan;

    /**
     * @param  array{type?: string, status?: string}  $filters
     * @return Collection<int, DiscountSubscriptionPlan>
     */
    public function listForPlan(int $planId, array $filters): Collection;

    /**
     * @param  array{type?: string, status?: string}  $filters
     * @return LengthAwarePaginator<int, DiscountSubscriptionPlan>
     */
    public function paginateForPlan(int $planId, array $filters, int $perPage): LengthAwarePaginator;

    public function countForPlan(int $planId): int;

    public function hasActiveDiscount(int $planId, ?int $exceptId = null): bool;

    public function findActiveForPlan(int $planId): ?DiscountSubscriptionPlan;

    /**
     * Fetch the single active, non-expired discount for each of the given plan IDs
     * in one query, avoiding N+1 when iterating over all active plans.
     *
     * @param  list<int>  $planIds
     * @return array<int, DiscountSubscriptionPlan>  keyed by subscription_plan_id
     */
    public function findActiveForPlanIds(array $planIds): array;

    public function deleteAllForPlan(int $planId): void;
}
