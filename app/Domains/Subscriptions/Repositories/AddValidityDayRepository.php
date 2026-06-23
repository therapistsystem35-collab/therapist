<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Repositories;

use App\Domains\Subscriptions\Interface\Repositories\IAddValidityDayRepository;
use App\Domains\Subscriptions\Models\AddValidityDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AddValidityDayRepository implements IAddValidityDayRepository
{
    public function paginateForTherapist(int $therapistUserId, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return AddValidityDay::query()
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'validityPage', $page);
    }

    public function countForTherapist(int $therapistUserId): int
    {
        return AddValidityDay::query()
            ->where('therapist_id', $therapistUserId)
            ->count();
    }

    public function create(array $data): AddValidityDay
    {
        return AddValidityDay::query()->create($data);
    }
}
