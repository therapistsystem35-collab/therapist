<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Collection;

interface ISubscriptionPlanRepository
{
    public function create(array $data): SubscriptionPlan;

    public function update(SubscriptionPlan $plan, array $data): SubscriptionPlan;

    public function findById(int $id): SubscriptionPlan;

    public function find(int $id): ?SubscriptionPlan;

    public function findForDisplay(int $id): SubscriptionPlan;

    public function existsByName(string $name): bool;

    /**
     * @return Collection<int, SubscriptionPlan>
     */
    public function listAll(?bool $isActive = null): Collection;

    /**
     * @return Collection<int, SubscriptionPlan>
     */
    public function listActiveForPublicDisplay(): Collection;

    /**
     * @return Collection<int, SubscriptionPlan>
     */
    public function listFiltered(ListSubscriptionPlansData $data): Collection;

    public function countSubscriptionsForPlan(int $planId): int;

    public function delete(SubscriptionPlan $plan): void;
}
