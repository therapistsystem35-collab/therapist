<?php

declare(strict_types=1);

namespace App\Domains\Automation\Enums;

/**
 * The approved Meta WhatsApp templates (WABA 1847330349596877), all language code "en". The exact
 * names in WhatsApp Manager live only in metaName(), so a rename is a one-line change.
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

    /** Online booking updates to the patient (BookingPatientMessage). Sent only once approved in Meta. */
    case BookingAccepted;

    case BookingRejected;

    case BookingChanged;

    case BookingCancelled;

    /**
     * A new patient is offered another time. Body 1 to 5 English half, 6 to 10 Arabic half, in
     * BookingChanged order: name, date, time, therapist, location line. Button 0 manage token.
     * NEEDS META APPROVAL.
     */
    case BookingTimeProposed;

    /** The language every approved template exists in. */
    public const string LANGUAGE = 'en';

    /** The host every approved URL button starts with. */
    public const string BUTTON_HOST = 'https://theralink.cloud';

    /**
     * URL buttons exactly as approved in WhatsApp Manager, keyed by button index. {{1}} is the
     * dynamic suffix a send fills in. A copy code button is not a URL button and is not listed.
     *
     * @return array<int, string>
     */
    public function buttonUrls(): array
    {
        return match ($this) {
            self::AppointmentReminder, self::BookingConfirmed => [
                0 => self::BUTTON_HOST.'/map/{{1}}',
                1 => self::BUTTON_HOST.'/contact/{{1}}',
            ],
            self::AppointmentReminderPrivate => [0 => self::BUTTON_HOST.'/contact/{{1}}'],
            self::SubscriptionExpiry => [0 => self::BUTTON_HOST.'/physio-dashboard/subscription'],
            self::LoginReady => [0 => self::BUTTON_HOST.'/{{1}}'],
            self::AccountLocked => [0 => self::BUTTON_HOST.'/forgot-password'],
            self::AccountActivation => [0 => self::BUTTON_HOST.'/activate/{{1}}'],
            self::VerificationCode => [],
            self::BookingAccepted, self::BookingChanged => [
                0 => self::BUTTON_HOST.'/map/{{1}}',
                1 => self::BUTTON_HOST.'/booking/{{1}}',
            ],
            self::BookingRejected, self::BookingCancelled => [0 => self::BUTTON_HOST.'/booking/{{1}}'],
            // Accept and Reject: both carry the manage token, opening the page changes nothing.
            self::BookingTimeProposed => [
                0 => self::BUTTON_HOST.'/booking/accept/{{1}}',
                1 => self::BUTTON_HOST.'/booking/reject/{{1}}',
            ],
        };
    }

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
            self::BookingAccepted => 'booking_accepted',
            self::BookingRejected => 'booking_rejected',
            self::BookingChanged => 'booking_changed',
            self::BookingCancelled => 'booking_cancelled',
            self::BookingTimeProposed => 'booking_time_proposed',
        };
    }
}
