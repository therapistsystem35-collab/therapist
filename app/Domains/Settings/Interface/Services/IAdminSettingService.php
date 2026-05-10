<?php

declare(strict_types=1);

namespace App\Domains\Settings\Interface\Services;

use App\Domains\Settings\DTO\UpdateBrandingSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\DTO\UpdateUploadSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;

interface IAdminSettingService
{
    public function getOrCreate(): AdminSetting;

    public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting;

    public function updateBranding(UpdateBrandingSettingsDTO $dto): AdminSetting;

    public function updateUpload(UpdateUploadSettingsDTO $dto): AdminSetting;

    public function updateNotifications(UpdateNotificationSettingsDTO $dto): AdminSetting;
}
