<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SubscriptionRepository implements ISubscriptionRepository
{
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $query = Subscription::query()
            ->with(['plan:id,name'])
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id');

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
}
