<?php

declare(strict_types=1);

use App\Domains\Settings\DTO\UpdateActivationLimitSettingsDTO;
use App\Domains\Settings\DTO\UpdateGeneralSettingsDTO;
use App\Domains\Settings\DTO\UpdateNotificationSettingsDTO;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\WaitingList\Support\WaitingListVisibility;

function waitingListVisibilityWithSetting(bool $enabled): WaitingListVisibility
{
    return new WaitingListVisibility(new class($enabled) implements IAdminSettingService
    {
        public function __construct(private readonly bool $enabled) {}

        public function getOrCreate(): AdminSetting
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function isPlansPurchaseEnabled(): bool
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function isWaitingListEnabled(): bool
        {
            return $this->enabled;
        }

        public function areWhatsAppRemindersEnabled(): bool
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function updateGeneral(UpdateGeneralSettingsDTO $dto): AdminSetting
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function updateNotifications(UpdateNotificationSettingsDTO $dto): AdminSetting
        {
            throw new RuntimeException('Not used in this test.');
        }

        public function updateActivationLimits(UpdateActivationLimitSettingsDTO $dto): AdminSetting
        {
            throw new RuntimeException('Not used in this test.');
        }
    });
}

it('is open when the admin setting is enabled', function (): void {
    expect(waitingListVisibilityWithSetting(true)->isOpen())->toBeTrue();
});

it('is closed when the admin setting is disabled', function (): void {
    expect(waitingListVisibilityWithSetting(false)->isOpen())->toBeFalse();
});
