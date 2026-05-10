<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;

class UpdateGeneralSettingsAction
{
    public function __construct(
        private readonly IAdminSettingService $service,
    ) {}

    public function execute(UpdateGeneralSettingsDTO $dto): AdminSetting
    {
        return $this->service->updateGeneral($dto);
    }
}
