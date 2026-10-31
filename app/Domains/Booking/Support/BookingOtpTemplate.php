<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Core\ExceptionHandling\SystemErrorReporter;
use Illuminate\Support\Facades\Cache;

/**
 * Picks the booking OTP template for the patient's language. Booking never
 * uses the password reset template: its wording is wrong for patients.
 * Twilio needs one Content SID per language. Meta sends the shared
 * verification_code template, which exists in English only.
 */
final class BookingOtpTemplate
{
    public const array LOCALES = ['en', 'ar'];

    private const int REPORT_WINDOW_SECONDS = 3600;

    /**
     * The current app locale when supported, otherwise en.
     */
    public static function locale(): string
    {
        $locale = strtolower(substr((string) app()->getLocale(), 0, 2));

        return in_array($locale, self::LOCALES, true) ? $locale : 'en';
    }

    /**
     * Content SID for the current locale, or null when it is not configured.
     */
    public static function sid(): ?string
    {
        $sid = trim((string) config('services.twilio.whatsapp_booking_otp_template_'.self::locale()));

        return $sid === '' ? null : $sid;
    }

    /**
     * Reports a missing template once per locale per hour, so a misconfigured
     * deploy does not write one system error per patient.
     */
    public static function reportMissing(): void
    {
        $locale = self::locale();

        if (! Cache::add('booking:otp-template-missing:'.$locale, true, self::REPORT_WINDOW_SECONDS)) {
            return;
        }

        SystemErrorReporter::report('booking.otp_template_missing', 'error', [
            'locale' => $locale,
            'env_key' => 'TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_'.strtoupper($locale),
        ]);
    }
}
