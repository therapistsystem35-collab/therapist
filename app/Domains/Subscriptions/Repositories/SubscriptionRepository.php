<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class SubscriptionRepository implements ISubscriptionRepository
{
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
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

        if ($status === 'active') {
            $query->whereNull('cancelled_at');
        } elseif ($status === 'cancelled') {
            $query->whereNotNull('cancelled_at');
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function ($inner) use ($like): void {
                $inner->whereHas('plan', static fn ($planQuery) => $planQuery->where('name', 'like', $like))
                    ->orWhere('plan_json->name', 'like', $like);
            });
        }

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    public function create(array $data): Subscription
    {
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

    public function findLatestCancellablePlanSubscriptionForTherapist(int $therapistUserId): ?Subscription
    {
        return Subscription::query()
            ->with(['plan:id,name,max_patients,max_storage_mb'])
            ->where('therapist_id', $therapistUserId)
            ->whereNotNull('plan_id')
            ->whereNull('cancelled_at')
            ->orderByDesc('id')
            ->first();
    }

    public function markCancelled(Subscription $subscription, Carbon $cancelledAt): Subscription
    {
        $subscription->update([
            'cancelled_at' => $cancelledAt,
        ]);

        return $subscription->refresh();
    }
}
