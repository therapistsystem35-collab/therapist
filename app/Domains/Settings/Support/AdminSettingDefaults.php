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
            'maintenance_mode' => false,
            'plans_purchase_enabled' => true,
            'whatsapp_reminders_enabled' => true,
            'login_turnstile_enabled' => true,
            'online_booking_enabled' => true,
            'payment_reminder' => true,
            'expiry_reminders' => true,
            'activation_sends_per_therapist_per_hour' => 30,
            'activation_sends_per_patient_per_15min' => 3,
        ];
    }
}
