<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\Subscription;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ISubscriptionRepository
{
    /**
     * @param  array{search?: string|null, status?: string|null}  $filters
     */
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    public function findLatestForTherapist(int $therapistUserId): ?Subscription;

    public function findLatestPlanSubscriptionForTherapist(int $therapistUserId): ?Subscription;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Subscription;
}
