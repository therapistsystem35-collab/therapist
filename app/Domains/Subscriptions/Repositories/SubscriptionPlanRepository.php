<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\DTO\ListSubscriptionPlansData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionPlanRepository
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

    public function find(int $id): ?SubscriptionPlan
    {
        return SubscriptionPlan::query()->find($id);
    }

    public function findForDisplay(int $id): SubscriptionPlan
    {
        return SubscriptionPlan::query()
            ->with([
                'subscriptions' => static fn ($query) => $query
                    ->with(['therapist:id,first_name,middle_name,last_name,email', 'plan:id,name'])
                    ->orderByDesc('id'),
            ])
            ->findOrFail($id);
    }

    /**
     * @return LengthAwarePaginator<int, Subscription>
     */
    public function paginateSubscriptions(int $planId, int $perPage, int $page): LengthAwarePaginator
    {
        return Subscription::query()
            ->where('plan_id', $planId)
            ->with(['therapist:id,first_name,middle_name,last_name,email', 'plan:id,name'])
            ->orderByDesc('id')
            ->paginate(perPage: max(1, $perPage), page: max(1, $page));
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

    public function listActiveForPublicDisplay(): Collection
    {
        return SubscriptionPlan::query()
            ->select([
                'id',
                'name',
                'price',
                'max_patients',
                'max_storage_mb',
                'desc',
                'is_active',
                'has_1_month',
                'has_12_month',
            ])
            ->with([
                'discounts' => static fn ($query) => $query
                    ->select([
                        'id',
                        'subscription_plan_id',
                        'has_1_month',
                        'has_12_month',
                        'is_active',
                        'expiry_date',
                        'discount_type',
                        'discount_value',
                    ])
                    ->where('is_active', true)
                    ->where(static function ($query): void {
                        $query->whereNull('expiry_date')
                            ->orWhereDate('expiry_date', '>=', now()->toDateString());
                    })
                    ->orderByDesc('id'),
            ])
            ->where('is_active', true)
            ->where('is_free_trial', false)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Active, purchasable plans (free trials excluded), cheapest first, with
     * their feature JSON — for "Available on {plan}" upgrade hints.
     */
    public function listActivePaidByPrice(): Collection
    {
        return SubscriptionPlan::query()
            ->select(['id', 'name', 'price', 'features'])
            ->where('is_active', true)
            ->where('is_free_trial', false)
            ->orderBy('price')
            ->orderBy('id')
            ->get();
    }

    public function listFiltered(ListSubscriptionPlansData $data): Collection
    {
        $query = SubscriptionPlan::query()
            ->orderBy('name')
            ->orderBy('id');

        if ($data->isActive !== null) {
            $query->where('is_active', $data->isActive);
        }

        if ($data->billingMonths !== null) {
            $column = match ($data->billingMonths) {
                1 => 'has_1_month',
                12 => 'has_12_month',
                default => null,
            };

            if ($column !== null) {
                $query->where($column, true);
            }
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
