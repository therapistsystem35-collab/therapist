<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ITherapistSubscriptionHistoryService
{
    /**
     * @param  array{
     *     order?: string|null,
     *     date?: string|null,
     *     record_type?: string|null,
     *     search?: string|null,
     *     status?: string|null,
     * }  $filters
     */
    public function paginateForTherapist(int $therapistUserId, array $filters, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @return list<array{value: string, label: string}>
     */
    public function listCreatedDatesForTherapist(int $therapistUserId): array;
}
