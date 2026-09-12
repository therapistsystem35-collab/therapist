<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SubscriptionRepository implements ISubscriptionRepository
{
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->queryForTherapist($therapistUserId, $filters)
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function listForTherapist(int $therapistUserId, array $filters): Collection
    {
        return $this->queryForTherapist($therapistUserId, $filters)->get();
    }

    /**
     * @param  array{search?: string|null, status?: string|null, order?: string|null, date?: string|null}  $filters
     * @return Builder<Subscription>
     */
    private function queryForTherapist(int $therapistUserId, array $filters): Builder
    {
        $query = Subscription::query()
            ->with(['plan:id,name'])
            ->where('therapist_id', $therapistUserId);

        $order = (string) ($filters['order'] ?? 'newest');

        if ($order === 'oldest') {
            $query->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $date = (string) ($filters['date'] ?? 'all');

        if ($date !== 'all' && $date !== '') {
            $query->whereDate('created_at', $date);
        }

        $status = (string) ($filters['status'] ?? 'all');

        if ($status === SubscriptionStatus::Active->value) {
            $query->where('status', SubscriptionStatus::Active);
        } elseif ($status === SubscriptionStatus::Cancelled->value) {
            $query->where('status', SubscriptionStatus::Cancelled);
        } elseif ($status === SubscriptionStatus::Expired->value) {
            $query->where('status', SubscriptionStatus::Expired);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function ($inner) use ($like): void {
                $inner->whereHas('plan', static fn ($planQuery) => $planQuery->where('name', 'like', $like))
                    ->orWhere('plan_json->name', 'like', $like);
            });
        }

        return $query;
    }

    public function create(array $data): Subscription
    {
        if (! array_key_exists('status', $data)) {
            $data['status'] = SubscriptionStatus::Active;
        }

        return Subscription::query()->create($data);
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return Subscription::query()
            ->where('therapist_id', $therapistUserId)
            ->count();
    }

    public function listCreatedDatesForTherapist(int $therapistUserId): array
    {
        $dates = Subscription::query()
            ->where('therapist_id', $therapistUserId)
            ->selectRaw('DATE(created_at) as subscription_date')
            ->distinct()
            ->orderByDesc('subscription_date')
            ->pluck('subscription_date');

        return $dates
            ->map(static fn (mixed $date): array => [
                'value' => (string) $date,
                'label' => Carbon::parse((string) $date)->format('M j, Y'),
            ])
            ->values()
            ->all();
    }

    public function findLatestForTherapist(int $therapistUserId): ?Subscription
    {
        return Subscription::query()
            ->with(['plan:id,name,max_patients,max_storage_mb'])
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->first();
    }

    public function findLatestPlanSubscriptionForTherapist(int $therapistUserId): ?Subscription
    {
        return Subscription::query()
            ->with(['plan:id,name,max_patients,max_storage_mb'])
            ->where('therapist_id', $therapistUserId)
            ->whereNotNull('plan_id')
            ->orderByDesc('id')
            ->first();
    }

    public function findTherapistUserIdsWithCurrentPlan(int $planId): array
    {
        if ($planId <= 0) {
            return [];
        }

        /** @var list<int> */
        return Subscription::query()
            ->whereNotNull('plan_id')
            ->where('plan_id', $planId)
            ->whereRaw(
                'id = (
                    SELECT MAX(s2.id)
                    FROM subscriptions s2
                    WHERE s2.therapist_id = subscriptions.therapist_id
                    AND s2.plan_id IS NOT NULL
                )',
            )
            ->orderBy('therapist_id')
            ->pluck('therapist_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    public function findLatestCancellablePlanSubscriptionForTherapist(int $therapistUserId): ?Subscription
    {
        return Subscription::query()
            ->with(['plan:id,name,max_patients,max_storage_mb'])
            ->where('therapist_id', $therapistUserId)
            ->whereNotNull('plan_id')
            ->where('status', SubscriptionStatus::Active)
            ->orderByDesc('id')
            ->first();
    }

    public function markCancelled(Subscription $subscription, Carbon $cancelledAt): Subscription
    {
        $subscription->update([
            'cancelled_at' => $cancelledAt,
            'status' => SubscriptionStatus::Cancelled,
        ]);

        return $subscription->refresh();
    }

    public function markExpired(Subscription $subscription): Subscription
    {
        if ($subscription->status === SubscriptionStatus::Expired) {
            return $subscription;
        }

        $subscription->update([
            'status' => SubscriptionStatus::Expired,
        ]);

        return $subscription->refresh();
    }

    public function cancelActiveRowsForTherapist(int $therapistUserId): int
    {
        $cancelledAt = now();

        return Subscription::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', SubscriptionStatus::Active)
            ->update([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => $cancelledAt,
            ]);
    }
}
