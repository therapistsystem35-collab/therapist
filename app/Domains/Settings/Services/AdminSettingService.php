<?php

declare(strict_types=1);

namespace App\Domains\Settings\Services;

use App\Domains\Settings\DTO\UpdateBrandingSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\DTO\UpdateUploadSettingsDTO;
use App\Domains\Settings\Interface\Repositories\IAdminSettingRepository;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;

class AdminSettingService implements IAdminSettingService
{
    public function __construct(
        private readonly IAdminSettingRepository $repository,
    ) {}

    public function getOrCreate(): AdminSetting
    {
        return $this->repository->getOrCreateDefaults(AdminSettingDefaults::defaults());
    }

    public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting
    {
        return $this->repository->update($this->getOrCreate(), $dto->toArray());
    }

    public function updateBranding(UpdateBrandingSettingsDTO $dto): AdminSetting
    {
        return $this->repository->update($this->getOrCreate(), $dto->toArray());
    }

    public function updateUpload(UpdateUploadSettingsDTO $dto): AdminSetting
    {
        return $this->repository->update($this->getOrCreate(), $dto->toArray());
    }

    public function updateNotifications(UpdateNotificationSettingsDTO $dto): AdminSetting
    {
        return $this->repository->update($this->getOrCreate(), $dto->toArray());
    }
}
