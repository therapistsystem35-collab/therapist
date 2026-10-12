<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/** Maps a Twilio content SID to the stable template key analytics groups by. */
final class WhatsAppTemplateKey
{
    public const string OTHER = 'other';

    /** @var array<string, string> template key => config key */
    private const array CONFIG = [
        'activation' => 'services.twilio.whatsapp_activation_template',
        'login_ready' => 'services.twilio.whatsapp_login_ready_template',
        'otp' => 'services.twilio.whatsapp_otp_template',
        'account_locked' => 'services.twilio.whatsapp_account_locked_template',
        'reminder_clinic' => 'services.twilio.whatsapp_appointment_reminder_template',
        'reminder_private' => 'services.twilio.whatsapp_appointment_reminder_private_template',
        'subscription_expiry' => 'services.twilio.whatsapp_subscription_expiry_template',
    ];

    public static function fromContentSid(?string $contentSid): string
    {
        $sid = trim((string) $contentSid);

        if ($sid === '') {
            return self::OTHER;
        }

        foreach (self::CONFIG as $key => $configKey) {
            if ($sid === trim((string) config($configKey))) {
                return $key;
            }
        }

        return self::OTHER;
    }
}
