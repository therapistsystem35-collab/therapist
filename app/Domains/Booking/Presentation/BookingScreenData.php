<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Enums\BookingScreen;
use App\Support\Localization\PublicLocale;
use Illuminate\Support\ViewErrorBag;

/**
 * The JSON document of one public booking screen: the props its presenter built (Presentation/Screens),
 * plus what every screen carries (locale, nav labels, Turnstile, the flashed errors and answers). The
 * copy is not sent: the React pages read lang/{locale}/booking.php through t(). No view is rendered.
 */
final class BookingScreenData
{
    /** Typed answers sent back after a failed step (never the bot check, the honeypot or the booking code). */
    private const array OLD_INPUT = ['full_name', 'phone', 'country'];

    /**
     * @param  array<string, mixed>  $props  plain JSON values
     * @return array<string, mixed>
     */
    public static function payload(BookingScreen $screen, array $props): array
    {
        $locale = app()->getLocale();
        $turnstile = (bool) config('services.turnstile.enabled');

        return [
            'screen' => $screen->value,
            'locale' => $locale,
            // The languages the switcher offers (PublicLocale::supported()).
            'locales' => PublicLocale::supported(),
            'dir' => PublicLocale::direction($locale),
            'nav' => [
                'logo_alt' => __('site.nav.logo_alt'),
                'locale_en' => __('site.nav.locale_en'),
                'locale_ar' => __('site.nav.locale_ar'),
                'locale_fr' => __('site.nav.locale_fr'),
                'locale_menu' => __('site.nav.locale_menu_aria_label'),
            ],
            'turnstile_enabled' => $turnstile,
            'turnstile_site_key' => $turnstile ? (string) config('services.turnstile.site_key') : '',
            'props' => self::withSession($props),
        ];
    }

    /**
     * Flashed state a screen shows after a redirect: field errors, the patient's own typed answers,
     * and a one-line notice (unless the screen shows its own `notice`). Only present when there is
     * something to show.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private static function withSession(array $props): array
    {
        $errors = session('errors');

        if ($errors instanceof ViewErrorBag && $errors->any()) {
            $props['errors'] = $errors->getBag('default')->getMessages();
        }

        $old = array_intersect_key((array) session()->getOldInput(), array_flip(self::OLD_INPUT));

        if ($old !== []) {
            $props['old'] = $old;
        }

        $notice = session('booking_notice');

        if (is_string($notice) && $notice !== '' && ! array_key_exists('notice', $props)) {
            $props['bookingNotice'] = $notice;
        }

        return $props;
    }
}
