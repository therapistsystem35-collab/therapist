<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

use App\Domains\Therapists\Models\QuotaLimit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IQuotaLimitRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): QuotaLimit;
}
