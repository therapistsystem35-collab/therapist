<?php

declare(strict_types=1);

namespace App\Domains\Settings\Actions;

use App\Domains\Settings\DTO\UpdateUploadSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;

class UpdateUploadSettingsAction
{
    public function __construct(
        private readonly IAdminSettingService $service,
    ) {}

    public function execute(UpdateUploadSettingsDTO $dto): AdminSetting
    {
        return $this->service->updateUpload($dto);
    }
}
