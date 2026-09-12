<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Services\Contracts;

use App\Domains\WaitingList\DTO\JoinWaitingListData;
use App\Domains\WaitingList\DTO\WaitingListFilterData;
use App\Domains\WaitingList\Models\WaitingListEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IWaitingListService
{
    public function join(JoinWaitingListData $data): WaitingListEntry;

    public function paginateForAdmin(
        WaitingListFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;
}
