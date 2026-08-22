<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Actions;

use App\Domains\WaitingList\DTOs\JoinWaitingListData;
use App\Domains\WaitingList\Models\WaitingListEntry;
use App\Domains\WaitingList\Services\Contracts\IWaitingListService;

final class JoinWaitingListAction
{
    public function __construct(
        private readonly IWaitingListService $service,
    ) {}

    public function execute(JoinWaitingListData $data): WaitingListEntry
    {
        return $this->service->join($data);
    }
}
