<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Settings\Models\AdminSetting;

class UpdateNotificationSettingsAction
{
    public function __construct(
        private readonly AdminSettingService $service,
    ) {}

    public function execute(UpdateNotificationSettingsDTO $dto): AdminSetting
    {
        return $this->service->updateNotifications($dto);
    }
}
