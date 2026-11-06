<?php

declare(strict_types=1);

namespace App\Domains\Settings\Requests;

/**
 * Admin system settings: the general toggles and the activation-link limits. Field names keep the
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
}
