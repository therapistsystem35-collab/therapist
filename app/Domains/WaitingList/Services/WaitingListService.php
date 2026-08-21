<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Services;

use App\Domains\WaitingList\DTOs\JoinWaitingListData;
use App\Domains\WaitingList\DTOs\WaitingListFilterData;
use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Domains\WaitingList\Repositories\Contracts\IWaitingListEntryRepository;
use App\Domains\WaitingList\Services\Contracts\IWaitingListService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class WaitingListService implements IWaitingListService
{
    public function __construct(
        private readonly IWaitingListEntryRepository $repository,
    ) {}

    public function join(JoinWaitingListData $data): WaitingListEntry
    {
        return $this->repository->create($data);
    }

    public function paginateForAdmin(
        WaitingListFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->repository->paginate($filters, $perPage, $page);
    }
}
