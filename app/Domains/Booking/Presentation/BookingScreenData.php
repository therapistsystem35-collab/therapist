<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Domains\Booking\Enums\BookingScreen;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingViewSerializer;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Vite;

/**
 * The JSON document of one public booking screen: what the controller built, plus what every
 * screen carries (locale, copy, nav labels, Turnstile, the therapist's display name, the header).
 * No view is rendered.
 */
final class BookingScreenData
{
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

        return $data;
    }
}
