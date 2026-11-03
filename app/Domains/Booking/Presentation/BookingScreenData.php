<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Support\BookingContactLinks;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingViewSerializer;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ViewErrorBag;

/**
 * The JSON document of one public booking screen: what the controller built, plus what every
 * screen carries (locale, copy, nav labels, Turnstile, the therapist's display name, the header).
 * No view is rendered.
 */
final class BookingScreenData
{
    /** Typed answers sent back after a failed step (never the bot check or the honeypot). */
    private const array OLD_INPUT = ['full_name', 'phone', 'country', 'file_number'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function payload(BookingScreen $screen, array $data): array
    {
        $locale = app()->getLocale();
        $turnstile = (bool) config('services.turnstile.enabled');

        return [
            'screen' => $screen->value,
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            'copy' => trans('booking'),
            'nav' => [
                'logo_alt' => __('site.nav.logo_alt'),
                'locale_en' => __('site.nav.locale_en'),
                'locale_ar' => __('site.nav.locale_ar'),
                'locale_menu' => __('site.nav.locale_menu_aria_label'),
            ],
            'turnstile_enabled' => $turnstile,
            'turnstile_site_key' => $turnstile ? (string) config('services.turnstile.site_key') : '',
            'props' => BookingViewSerializer::from(self::props($data)),
        ];
    }

    /**
     * The controller's data plus the keys every screen adds, in this order.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function props(array $data): array
    {
        if (! array_key_exists('cspNonce', $data)) {
            $data['cspNonce'] = Vite::cspNonce() ?? Vite::useCspNonce();
        }

        $therapist = $data['therapist'] ?? null;

        if ($therapist instanceof User && ! array_key_exists('therapistName', $data)) {
            $data['therapistName'] = BookingTherapistName::for($therapist);
        }

        $data['header'] = app(BookingHeaderData::class)->for($data);

        return self::withSession(self::withDisplay($data));
    }

    /**
     * What the screens used to work out while rendering: the clinic's call and WhatsApp links, the
     * summary time as the patient reads it, and the day heading of each "this time was taken" day.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withDisplay(array $data): array
    {
        $phone = $data['clinicPhone'] ?? null;

        if (is_string($phone) && $phone !== '') {
            $data['clinicLinks'] = [
                'call' => BookingContactLinks::tel($phone),
                'whatsApp' => BookingContactLinks::whatsApp($phone),
            ];
        }

        $summary = $data['summary'] ?? null;

        if (is_array($summary) && is_string($summary['time'] ?? null) && $summary['time'] !== '' && ! isset($summary['timeLabel'])) {
            $data['summary']['timeLabel'] = BookingPatientDate::time($summary['time']);
        }

        $slots = $data['slots'] ?? null;

        if (is_array($slots) && $slots !== []) {
            $days = [];

            foreach ($slots as $slot) {
                if ($slot instanceof SlotData && ! isset($days[$slot->date])) {
                    $days[$slot->date] = BookingPatientDate::day(CarbonImmutable::parse($slot->date));
                }
            }

            $data['slotDays'] = $days;
        }

        return $data;
    }

    /**
     * Flashed state a screen shows after a redirect: field errors, the patient's own typed answers,
     * and a one-line notice. Only present when there is something to show.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withSession(array $data): array
    {
        $errors = session('errors');

        if ($errors instanceof ViewErrorBag && $errors->any()) {
            $data['errors'] = $errors->getBag('default')->getMessages();
        }

        $old = array_intersect_key((array) session()->getOldInput(), array_flip(self::OLD_INPUT));

        if ($old !== []) {
            $data['old'] = $old;
        }

        $notice = session('booking_notice');

        if (is_string($notice) && $notice !== '' && ! array_key_exists('notice', $data)) {
            $data['bookingNotice'] = $notice;
        }

        return $data;
    }
}
