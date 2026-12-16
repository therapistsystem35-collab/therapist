<?php

declare(strict_types=1);

namespace App\Domains\Settings\Requests;

use App\Core\Spa\PortalTheme;
use Illuminate\Validation\Rule;

/**
 * Admin system settings: the general toggles, the activation-link limits and the admin's portal theme. Field names keep the
 * page's form prefixes (`formGeneral.*`, `formActivationLimits.*`). Notifications use UpdateNotificationSettingsRules.
 */
final class AdminSystemSettingsRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function general(): array
    {
        return [
            'formGeneral.maintenance_mode' => ['boolean'],
            'formGeneral.plans_purchase_enabled' => ['boolean'],
            'formGeneral.waiting_list_enabled' => ['boolean'],
            'formGeneral.whatsapp_reminders_enabled' => ['boolean'],
            'formGeneral.login_turnstile_enabled' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function generalAttributes(): array
    {
        return [
            'formGeneral.maintenance_mode' => 'maintenance mode',
            'formGeneral.plans_purchase_enabled' => 'plans purchasing',
            'formGeneral.waiting_list_enabled' => 'waiting list homepage visibility',
            'formGeneral.whatsapp_reminders_enabled' => 'whatsapp reminders and activation messages',
            'formGeneral.login_turnstile_enabled' => 'login turnstile check',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function activationLimits(): array
    {
        return [
            'formActivationLimits.activation_sends_per_therapist_per_hour' => ['required', 'integer', 'min:1'],
            'formActivationLimits.activation_sends_per_patient_per_15min' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function activationLimitsAttributes(): array
    {
        return [
            'formActivationLimits.activation_sends_per_therapist_per_hour' => 'activation sends per therapist per hour',
            'formActivationLimits.activation_sends_per_patient_per_15min' => 'activation sends per patient per 15 minutes',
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
}
