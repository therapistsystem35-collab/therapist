<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\Submissions\Support;

use App\Domains\Settings\Services\AdminSettingService;

final class WaitingListVisibility
{
    public function __construct(
        private readonly AdminSettingService $adminSettingService,
    ) {}

    public function isOpen(): bool
    {
        return $this->adminSettingService->isWaitingListEnabled();
    }
}
