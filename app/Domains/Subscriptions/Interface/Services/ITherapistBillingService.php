<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ITherapistBillingService
{
    /**
     * @param  array{
     *     status?: string|null,
     *     order?: string|null,
     * }  $filters
     */
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @return array{
     *     total_paid: float,
     *     paid_count: int,
     *     failed_count: int,
     *     outstanding_count: int,
     * }
     */
    public function statsForTherapist(int $therapistUserId): array;
}
