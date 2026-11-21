<?php

declare(strict_types=1);

namespace App\Domains\Settings\Interface;

/** Reads admin_settings.maintenance_mode once per request. Writes go through AdminSettingService (audited). */
interface IMaintenanceModeRepository
{
    public function isEnabled(): bool;

    /** Drops the per-request value after a write, so the next read sees it. */
    public function forget(): void;
}
