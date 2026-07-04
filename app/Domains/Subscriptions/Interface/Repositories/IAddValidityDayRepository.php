<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\AddValidityDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IAddValidityDayRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator;

    /**
     * @param  array{order?: string|null, date?: string|null}  $filters
     * @return Collection<int, AddValidityDay>
     */
    public function listForTherapist(int $therapistUserId, array $filters): Collection;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @return list<array{value: string, label: string}>
     */
    public function listCreatedDatesForTherapist(int $therapistUserId): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AddValidityDay;
}
