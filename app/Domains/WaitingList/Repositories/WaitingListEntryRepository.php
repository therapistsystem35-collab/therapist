<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Repositories;

use App\Domains\WaitingList\DTOs\JoinWaitingListData;
use App\Domains\WaitingList\DTOs\WaitingListFilterData;
use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Domains\WaitingList\Repositories\Contracts\IWaitingListEntryRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class WaitingListEntryRepository implements IWaitingListEntryRepository
{
    public function create(JoinWaitingListData $data): WaitingListEntry
    {
        return WaitingListEntry::query()->create([
            'full_name' => $data->fullName,
            'phone' => $data->phone,
            'phone_digits' => $data->phoneDigits,
            'email' => $data->email,
            'ip_address' => $data->ipAddress,
        ]);
    }

    public function paginate(
        WaitingListFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        $query = WaitingListEntry::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($filters->search !== null && $filters->search !== '') {
            $like = '%'.$filters->search.'%';

            $query->where(function (Builder $builder) use ($like): void {
                $builder->whereRaw('LOWER(full_name) LIKE LOWER(?)', [$like])
                    ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE LOWER(?)', [$like])
                    ->orWhere('phone', 'like', $like);
            });
        }

        return $query->paginate(
            perPage: $perPage,
            pageName: 'waitingListPage',
            page: $page,
        );
    }
}
