<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Repositories;

use App\Domains\Subscriptions\Models\AddValidityDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAddValidityDayRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AddValidityDay;
}
