<?php

declare(strict_types=1);

namespace App\Domains\Settings\Support;

/**
 * Single source of truth for the singleton admin_settings row defaults.
 * Consumed by both the seeder and the service when auto-creating the row.
 */
final class AdminSettingDefaults
{
    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'time_zone' => 'UTC',
            'session_timeout' => 30,
            'maintenance_mode' => false,
            'payment_reminder' => true,
            'expiry_reminders' => true,
        ];
    }
}
