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

    public function deleteAllForPlan(int $planId): void;
}
