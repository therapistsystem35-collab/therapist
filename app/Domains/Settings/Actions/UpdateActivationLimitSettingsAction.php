<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;

class UpdateActivationLimitSettingsAction
{
    public function __construct(
        private readonly IAdminSettingService $service,
    ) {}

    public function execute(UpdateActivationLimitSettingsDTO $dto): AdminSetting
    {
        return $this->service->updateActivationLimits($dto);
    }
}
