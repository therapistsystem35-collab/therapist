<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Support;

use App\Domains\Settings\Interface\Services\IAdminSettingService;

final class WaitingListVisibility
{
    public function __construct(
        private readonly IAdminSettingService $adminSettingService,
    ) {}

    public function isOpen(): bool
    {
        return $this->adminSettingService->isWaitingListEnabled();
    }
}
