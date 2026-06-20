<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionPlanRepository implements ISubscriptionPlanRepository
{
    public function create(array $data): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create($data);
    }

    public function update(SubscriptionPlan $plan, array $data): SubscriptionPlan
    {
        $plan->update($data);

        return $plan->fresh();
    }

    public function findById(int $id): SubscriptionPlan
    {
        return SubscriptionPlan::query()->findOrFail($id);
    }

    public function existsByName(string $name): bool
    {
        return SubscriptionPlan::query()->where('name', $name)->exists();
    }

    public function listAll(?bool $isActive = null): Collection
    {
        $query = SubscriptionPlan::query()
            ->orderBy('name')
            ->orderBy('id');

        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        return $query->get();
    }

    public function countSubscriptionsForPlan(int $planId): int
    {
        return Subscription::query()
            ->where('plan_id', $planId)
            ->count();
    }

    public function delete(SubscriptionPlan $plan): void
    {
        $plan->delete();
    }
}
