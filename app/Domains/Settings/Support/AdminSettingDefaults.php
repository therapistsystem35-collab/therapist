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
            'system_name' => 'Therapist Management System',
            'brand_logo_url' => null,
            'primary_color' => '#3e6ab3',
            'time_zone' => 'UTC',
            'session_timeout' => 30,
            'maintenance_mode' => false,
            'email_signature' => '— Therapist Management Team',
            'max_upload_size' => 20,
            'allowed_file_types' => ['pdf', 'jpg', 'png', 'docx'],
            'payment_reminder' => true,
            'expiry_reminders' => true,
        ];
    }
}
