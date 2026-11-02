<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Browsers keep the booking page. A JSON client gets the same view data, already translated.
 * Rendering the view first runs the header composers, then the HTML is discarded.
 */
final class BookingPageResponse
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data, int $status = 200): Response|JsonResponse
    {
        if (! request()->expectsJson()) {
            return response()->view($view, $data, $status);
        }

        $rendered = view($view, $data);
        $rendered->render();

        return response()->json([
            'screen' => str_contains($view, 'partials.times') ? 'times' : str_replace('booking.', '', $view),
            'locale' => app()->getLocale(),
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            'copy' => trans('booking'),
            'nav' => [
                'logo_alt' => __('public/nav.logo_alt'),
                'locale_en' => __('public/nav.locale_en'),
                'locale_ar' => __('public/nav.locale_ar'),
                'locale_menu' => __('public/nav.locale_menu_aria_label'),
            ],
            'turnstile_enabled' => (bool) config('services.turnstile.enabled'),
            'turnstile_site_key' => (bool) config('services.turnstile.enabled')
                ? (string) config('services.turnstile.site_key')
                : '',
            'props' => BookingViewSerializer::from($rendered->getData()),
        ], $status);
    }
}
