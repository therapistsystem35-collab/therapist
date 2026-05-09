<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Collection;

interface ISubscriptionPlanRepository
{
    public function create(array $data): SubscriptionPlan;

    public function update(SubscriptionPlan $plan, array $data): SubscriptionPlan;

    public function findById(int $id): SubscriptionPlan;

    public function existsByName(string $name): bool;

    /**
     * Distinct `sort_order` values currently persisted.
     *
     * @param  ?int  $exceptSubscriptionPlanId  Exclude this plan id (e.g. the row being updated).
     * @return list<int>
     */
    public function occupiedSortOrders(?int $exceptSubscriptionPlanId = null): array;

    /**
     * @return Collection<int, SubscriptionPlan>
     */
    public function listAll(?bool $isActive = null): Collection;

    public function countSubscriptionsForPlan(int $planId): int;

    public function delete(SubscriptionPlan $plan): void;
}
