<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Models\QuotaLimit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IQuotaLimitRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator;

    public function countForTherapist(int $therapistUserId): int;

    public function sumNumberForTherapist(int $therapistUserId, QuotaLimitType $type): int;

    public function findOwnedByTherapist(int $quotaLimitId, int $therapistUserId): ?QuotaLimit;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): QuotaLimit;

    public function delete(QuotaLimit $quotaLimit): void;
}
