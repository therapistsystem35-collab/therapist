<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionRepository;
use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SubscriptionRepository implements ISubscriptionRepository
{
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Subscription::query()
            ->with(['plan:id,name'])
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id');

        $status = (string) ($filters['status'] ?? 'all');

        if ($status === 'active') {
            $query
                ->whereNull('cancelled_at')
                ->where(function ($inner): void {
                    $inner->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', now()->toDateString());
                });
        } elseif ($status === 'expired') {
            $query
                ->whereNull('cancelled_at')
                ->whereNotNull('end_date')
                ->whereDate('end_date', '<', now()->toDateString());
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

        return $query->paginate($perPage);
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
}
