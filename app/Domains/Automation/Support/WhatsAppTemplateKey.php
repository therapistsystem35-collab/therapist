<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\Enums\WhatsAppTemplate;

/**
 * The stable template key outbound_messages and analytics group by. Rows logged before Twilio was
 * removed carry the same keys, so old and new sends of one message share a key.
 */
final class WhatsAppTemplateKey
{
    public const string OTHER = 'other';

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
            WhatsAppTemplate::BookingAccepted => 'booking_accepted',
            WhatsAppTemplate::BookingRejected => 'booking_rejected',
            WhatsAppTemplate::BookingChanged => 'booking_changed',
            WhatsAppTemplate::BookingCancelled => 'booking_cancelled',
            WhatsAppTemplate::BookingTimeProposed => 'booking_time_proposed',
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

    /**
     * The key of a Meta template name, or OTHER for a name no template has.
     */
    public static function forMetaName(string $metaName): string
    {
        foreach (WhatsAppTemplate::cases() as $template) {
            if ($template->metaName() === $metaName) {
                return self::fromMetaTemplate($template);
            }
        }

        return self::OTHER;
    }
}
