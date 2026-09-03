<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Repositories;

use App\Domains\Therapists\Enums\QuotaLimitType;
use App\Domains\Therapists\Interface\Repositories\IQuotaLimitRepository;
use App\Domains\Therapists\Models\QuotaLimit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class QuotaLimitRepository implements IQuotaLimitRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return QuotaLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'quotaLimitPage', $page);
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return QuotaLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->count();
    }

    public function sumNumberForTherapist(int $therapistUserId, QuotaLimitType $type): int
    {
        return (int) QuotaLimit::query()
            ->where('therapist_id', $therapistUserId)
            ->where('type', $type->value)
            ->sum('number');
    }

    public function findOwnedByTherapist(int $quotaLimitId, int $therapistUserId): ?QuotaLimit
    {
        return QuotaLimit::query()
            ->whereKey($quotaLimitId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function create(array $data): QuotaLimit
    {
        return QuotaLimit::query()->create($data);
    }

    public function delete(QuotaLimit $quotaLimit): void
    {
        $quotaLimit->delete();
    }
}
