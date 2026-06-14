<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Domains\Settings\Interface\Services\IAdminSettingService;

final class MaintenanceModeLoginService
{
    public function __construct(
        private readonly IAdminSettingService $adminSettingService,
    ) {}

    public function canLogin(string $email): bool
    {
        if ($this->isSuperAdminEmail($email)) {
            return true;
        }

        return ! $this->isMaintenanceModeEnabled();
    }

    public function isMaintenanceModeEnabled(): bool
    {
        return (bool) $this->adminSettingService->getOrCreate()->maintenance_mode;
    }

    public function isSuperAdminEmail(string $email): bool
    {
        $normalized = strtolower(trim($email));

        if ($normalized === '') {
            return false;
        }

        /** @var list<string> $superAdminEmails */
        $superAdminEmails = config('maintenance.super_admin_emails', []);

        foreach ($superAdminEmails as $superAdminEmail) {
            if (strtolower(trim((string) $superAdminEmail)) === $normalized) {
                return true;
            }
        }

        return false;
    }

    public function maintenanceBlockedMessage(): string
    {
        return 'The system is currently under maintenance. Please try again later.';
    }
}
