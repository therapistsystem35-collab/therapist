<?php

declare(strict_types=1);

namespace App\Domains\Settings\Requests;

use App\Core\Spa\PortalTheme;
use Illuminate\Validation\Rule;

/**
 * Admin system settings: the general toggles, the activation-link limits and the admin's portal theme. Field names keep the
 * page's forms. Notifications use UpdateNotificationSettingsRules.
 */
final class AdminSystemSettingsRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function general(): array
    {
        return [
            'maintenance_mode' => ['boolean'],
            'plans_purchase_enabled' => ['boolean'],
            'waiting_list_enabled' => ['boolean'],
            'whatsapp_reminders_enabled' => ['boolean'],
            'login_turnstile_enabled' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function generalAttributes(): array
    {
        return [
            'maintenance_mode' => 'maintenance mode',
            'plans_purchase_enabled' => 'plans purchasing',
            'waiting_list_enabled' => 'waiting list homepage visibility',
            'whatsapp_reminders_enabled' => 'whatsapp reminders and activation messages',
            'login_turnstile_enabled' => 'login turnstile check',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function activationLimits(): array
    {
        return [
            'activation_sends_per_therapist_per_hour' => ['required', 'integer', 'min:1'],
            'activation_sends_per_patient_per_15min' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function activationLimitsAttributes(): array
    {
        return [
            'activation_sends_per_therapist_per_hour' => 'activation sends per therapist per hour',
            'activation_sends_per_patient_per_15min' => 'activation sends per patient per 15 minutes',
        ];
    }

    /**
     * The signed-in admin's portal theme (colored | white | dark).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function theme(): array
    {
        return [
            'theme' => ['required', 'string', Rule::in(PortalTheme::PANEL_THEMES)],
        ];
    }

    /**
     * The manual database backup: the signed-in admin's own password, typed again.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function databaseBackup(): array
    {
        return [
            'password' => ['required', 'string', 'current_password'],
        ];
    }
}
