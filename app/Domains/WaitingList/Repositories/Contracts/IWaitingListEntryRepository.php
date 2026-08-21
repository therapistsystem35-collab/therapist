<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Repositories\Contracts;

use App\Domains\WaitingList\DTOs\JoinWaitingListData;
use App\Domains\WaitingList\DTOs\WaitingListFilterData;
use App\Domains\WaitingList\Models\WaitingListEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IWaitingListEntryRepository
{
    public function create(JoinWaitingListData $data): WaitingListEntry;

    public function paginate(
        WaitingListFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;
}
