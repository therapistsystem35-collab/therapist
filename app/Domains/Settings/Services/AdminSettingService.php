<?php

declare(strict_types=1);

namespace App\Domains\Settings\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Interface\IMaintenanceModeRepository;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Repositories\AdminSettingRepository;
use App\Domains\Settings\Support\AdminSettingDefaults;

class AdminSettingService
{
    public const string MAINTENANCE_SOURCE_SETTINGS = 'settings';

    public const string MAINTENANCE_SOURCE_ARTISAN = 'artisan';

    public function __construct(
        private readonly AdminSettingRepository $repository,
        private readonly AuditLogService $auditLogService,
        private readonly IMaintenanceModeRepository $maintenanceMode,
    ) {}

    public function getOrCreate(): AdminSetting
    {
        return $this->repository->getOrCreateDefaults(AdminSettingDefaults::defaults());
    }

    public function isPlansPurchaseEnabled(): bool
    {
        return (bool) $this->getOrCreate()->plans_purchase_enabled;
    }

    /** Whether the login form asks for a Turnstile check. The global TURNSTILE_ENABLED config still has to be on. */
    public function isLoginTurnstileEnabled(): bool
    {
        return (bool) $this->getOrCreate()->login_turnstile_enabled;
    }

    /**
     * Whether new online bookings are open platform wide (admin Settings, Online booking). Off is a pause: booked
     * appointments, manage links and waiting requests keep working. BOOKING_ENABLED still has to be on.
     */
    public function isOnlineBookingEnabled(): bool
    {
        return (bool) $this->getOrCreate()->online_booking_enabled;
    }

    public function areWhatsAppRemindersEnabled(): bool
    {
        return (bool) $this->getOrCreate()->whatsapp_reminders_enabled;
    }

    /** The daily messaging limit Meta last reported, or null before it reported one. */
    public function whatsAppMessagingLimit(): ?int
    {
        $limit = $this->getOrCreate()->whatsapp_messaging_limit;

        return $limit !== null ? (int) $limit : null;
    }

    public function whatsAppQualityRating(): ?string
    {
        $rating = $this->getOrCreate()->whatsapp_quality_rating;

        return $rating !== null ? (string) $rating : null;
    }

    /**
     * The daily messaging limit Meta reported; null when Meta reports no fixed limit. Not audited:
     * Meta reports it, no person changed it.
     */
    public function recordWhatsAppMessagingLimit(?int $limit): void
    {
        $this->getOrCreate()->forceFill([
            'whatsapp_messaging_limit' => $limit,
            'whatsapp_account_checked_at' => now(),
        ])->save();
    }

    /** The quality rating Meta reported (GREEN, YELLOW, RED, UNKNOWN). Not audited, as above. */
    public function recordWhatsAppQualityRating(string $rating): void
    {
        $this->getOrCreate()->forceFill([
            'whatsapp_quality_rating' => mb_substr($rating, 0, 10),
            'whatsapp_account_checked_at' => now(),
        ])->save();
    }

    public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting
    {
        $setting = $this->getOrCreate();
        $incoming = $dto->toArray();

        return $this->applyUpdateWithAudit($setting, $incoming, self::MAINTENANCE_SOURCE_SETTINGS);
    }

    /**
     * Turns maintenance mode on or off outside the Settings page (theralink:maintenance).
     * Audited as the same settings.updated diff. Returns false when it was already in that state.
     */
    public function setMaintenanceMode(bool $enabled, string $source): bool
    {
        $setting = $this->getOrCreate();

        if ((bool) $setting->maintenance_mode === $enabled) {
            return false;
        }

        $this->applyUpdateWithAudit($setting, ['maintenance_mode' => $enabled], $source);

        return true;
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
    private function applyUpdateWithAudit(AdminSetting $setting, array $incoming, ?string $maintenanceSource = null): AdminSetting
    {
        $diff = $this->buildFieldDiff($setting, $incoming);

        if ($diff === []) {
            return $setting;
        }

        $updated = $this->repository->update($setting, $incoming);

        if (isset($diff['maintenance_mode'])) {
            // Kept inside the field's entry so the activity text still lists only changed fields.
            $diff['maintenance_mode']['source'] = $maintenanceSource ?? self::MAINTENANCE_SOURCE_SETTINGS;
            $this->maintenanceMode->forget();
        }

        $this->auditLogService->log(
            AuditAction::SettingsUpdated,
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
