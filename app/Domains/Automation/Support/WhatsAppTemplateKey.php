<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * The stable template key analytics groups by, for both providers: from a Twilio content SID or a
 * Meta template. Twilio and Meta sends of the same message share one key.
 */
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

    public static function fromMetaTemplate(WhatsAppTemplate $template): string
    {
        return match ($template) {
            WhatsAppTemplate::AppointmentReminder => 'reminder_clinic',
            WhatsAppTemplate::AppointmentReminderPrivate => 'reminder_private',
            WhatsAppTemplate::SubscriptionExpiry => 'subscription_expiry',
            WhatsAppTemplate::LoginReady => 'login_ready',
            WhatsAppTemplate::AccountLocked => 'account_locked',
            WhatsAppTemplate::AccountActivation => 'activation',
            WhatsAppTemplate::VerificationCode => 'otp',
            WhatsAppTemplate::BookingConfirmed => 'booking_confirmed',
        };
    }

    /**
     * The Meta template name behind a key, or null for a key no template has (auto_reply, other).
     */
    public static function metaNameFor(string $key): ?string
    {
        foreach (WhatsAppTemplate::cases() as $template) {
            if (self::fromMetaTemplate($template) === $key) {
                return $template->metaName();
            }
        }

        return null;
    }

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
