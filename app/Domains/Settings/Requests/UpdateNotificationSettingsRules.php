<?php

declare(strict_types=1);

namespace App\Domains\Settings\Requests;

final class UpdateNotificationSettingsRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'formNotifications.payment_reminder' => ['required', 'boolean'],
            'formNotifications.expiry_reminders' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'formNotifications.payment_reminder' => 'payment reminders',
            'formNotifications.expiry_reminders' => 'expiry reminders',
        ];
    }
}
