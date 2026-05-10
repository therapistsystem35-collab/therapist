<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\DTO\UpdateBrandingSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;

class UpdateBrandingSettingsAction
{
    public function __construct(
        private readonly IAdminSettingService $service,
    ) {}

    public function execute(UpdateBrandingSettingsDTO $dto): AdminSetting
    {
        return $this->service->updateBranding($dto);
    }
}
