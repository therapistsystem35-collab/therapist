<?php

declare(strict_types=1);

namespace App\Domains\Automation\Enums;

/**
 * The approved Meta WhatsApp templates (WABA 1847330349596877), all language code "en". The exact
 * names in WhatsApp Manager live only in metaName(), so a rename is a one-line change. Twilio
 * ignores this and keeps sending by Content SID until cutover.
 */
enum WhatsAppTemplate
{
    /** Body 1 to 6 English half, 7 to 12 Arabic half. Buttons: 0 map code, 1 contact code. */
    case AppointmentReminder;

    /** Body 1 to 5 English half, 6 to 10 Arabic half. Button 0 contact code. */
    case AppointmentReminderPrivate;

    /** Body 1 therapist name, 2 the same name for the Arabic half. Static button. */
    case SubscriptionExpiry;

    /** No body params. Button 0 is the path after https://theralink.cloud/. */
    case LoginReady;

    /** No params. */
    case AccountLocked;

    /** Button 0 is the bare activation token. */
    case AccountActivation;

    /** Authentication category, English only. Body 1 and button 0 are both the code. */
    case VerificationCode;

    /** Same params and buttons as AppointmentReminder. New online booking patients only. */
    case BookingConfirmed;

    /** The language every approved template exists in. */
    public const string LANGUAGE = 'en';

    public function metaName(): string
    {
        return match ($this) {
            self::AppointmentReminder => 'appointment_reminder',
            self::AppointmentReminderPrivate => 'appointment_reminder_private',
            // Exactly as approved in WhatsApp Manager.
            self::SubscriptionExpiry => 'subscription_expirysubscription_reminder___',
            self::LoginReady => 'login_ready',
            self::AccountLocked => 'account_locked',
            self::AccountActivation => 'account_activation',
            self::VerificationCode => 'verification_code',
            self::BookingConfirmed => 'booking_confirmed',
        };
    }
}
