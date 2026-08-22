<?php

declare(strict_types=1);

namespace App\Domains\Settings\Services;

use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Interface\Repositories\IAdminSettingRepository;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

class AdminSettingService implements IAdminSettingService
{
    public function __construct(
        private readonly IAdminSettingRepository $repository,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function getOrCreate(): AdminSetting
    {
        return $this->repository->getOrCreateDefaults(AdminSettingDefaults::defaults());
    }

    public function isPlansPurchaseEnabled(): bool
    {
        return (bool) $this->getOrCreate()->plans_purchase_enabled;
    }

    public function isWaitingListEnabled(): bool
    {
        return (bool) $this->getOrCreate()->waiting_list_enabled;
    }

    public function areWhatsAppRemindersEnabled(): bool
    {
        return (bool) $this->getOrCreate()->whatsapp_reminders_enabled;
    }

    public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting
    {
        $setting = $this->getOrCreate();
        $incoming = $dto->toArray();

        return $this->applyUpdateWithAudit($setting, $incoming);
    }

    public function updateNotifications(UpdateNotificationSettingsDTO $dto): AdminSetting
    {
        $setting = $this->getOrCreate();
        $incoming = $dto->toArray();

        return $this->applyUpdateWithAudit($setting, $incoming);
    }

    public function updateActivationLimits(UpdateActivationLimitSettingsDTO $dto): AdminSetting
    {
        $setting = $this->getOrCreate();
        $incoming = $dto->toArray();

        return $this->applyUpdateWithAudit($setting, $incoming);
    }

    /**
     * @param  array<string, mixed>  $incoming
     */
    private function applyUpdateWithAudit(AdminSetting $setting, array $incoming): AdminSetting
    {
        $diff = $this->buildFieldDiff($setting, $incoming);

        if ($diff === []) {
            return $setting;
        }

        $updated = $this->repository->update($setting, $incoming);

        $this->auditLogService->log(
            'settings.updated',
            $updated,
            null,
            [],
            $diff,
        );

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function buildFieldDiff(AdminSetting $setting, array $incoming): array
    {
        $diff = [];

        foreach ($incoming as $field => $newValue) {
            $oldValue = $setting->getAttribute($field);

            if ($oldValue === $newValue) {
                continue;
            }

            $diff[$field] = [
                'old' => $oldValue,
                'new' => $newValue,
            ];
        }

        return $diff;
    }
}
