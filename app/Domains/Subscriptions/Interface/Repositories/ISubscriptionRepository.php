<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ISubscriptionRepository
{
    /**
     * @param  array{search?: string|null, status?: string|null, order?: string|null, date?: string|null}  $filters
     */
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    /**
     * @param  array{search?: string|null, status?: string|null, order?: string|null, date?: string|null}  $filters
     * @return Collection<int, Subscription>
     */
    public function listForTherapist(int $therapistUserId, array $filters): Collection;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @return list<array{value: string, label: string}>
     */
    public function listCreatedDatesForTherapist(int $therapistUserId): array;

    public function findLatestForTherapist(int $therapistUserId): ?Subscription;

    public function findLatestPlanSubscriptionForTherapist(int $therapistUserId): ?Subscription;

    /**
     * Therapist user ids whose current (latest plan) subscription matches $planId.
     *
     * @return list<int>
     */
    public function findTherapistUserIdsWithCurrentPlan(int $planId): array;

    public function findLatestCancellablePlanSubscriptionForTherapist(int $therapistUserId): ?Subscription;

    public function markCancelled(Subscription $subscription, \Illuminate\Support\Carbon $cancelledAt): Subscription;

    public function markExpired(Subscription $subscription): Subscription;

    public function cancelActiveRowsForTherapist(int $therapistUserId): int;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Subscription;
}
