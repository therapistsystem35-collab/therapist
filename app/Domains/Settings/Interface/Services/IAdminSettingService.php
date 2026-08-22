<?php

declare(strict_types=1);

namespace App\Domains\Settings\Interface\Services;

use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Models\AdminSetting;

interface IAdminSettingService
{
    public function getOrCreate(): AdminSetting;

    public function isPlansPurchaseEnabled(): bool;

    public function isWaitingListEnabled(): bool;

    public function areWhatsAppRemindersEnabled(): bool;

    public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting;

    public function updateNotifications(UpdateNotificationSettingsDTO $dto): AdminSetting;

    public function updateActivationLimits(UpdateActivationLimitSettingsDTO $dto): AdminSetting;
}
