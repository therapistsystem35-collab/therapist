<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Wraps every public booking page (spec 4, 7.3, 15.4.8).
 *
 * 1. The whole feature is off behind BOOKING_ENABLED: 404.
 * 2. The booking routes sit outside the {locale} prefix, so the language comes from the
 *    tl_locale cookie. `?lang=en|ar` switches it and rewrites the cookie. `dir` follows the locale.
 * 3. noindex, no referrer (the manage link carries a secret), never cached.
 */
final class BookingPublicPage
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('booking.enabled'), 404);

        $requested = $request->query('lang');
        $switching = is_string($requested) && PublicLocale::isSupported($requested);
        $locale = $switching ? $requested : PublicLocale::fromCookie($request);

        App::setLocale($locale);

        view()->share([
            'locale' => $locale,
            'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);

        $response = $next($request);

        if ($switching) {
            $cookie = PublicLocale::cookieAttributes($locale);
            Cookie::queue(Cookie::make(
                $cookie['name'], $cookie['value'], $cookie['minutes'], $cookie['path'], $cookie['domain'],
                $cookie['secure'], $cookie['httpOnly'], $cookie['raw'], $cookie['sameSite'],
            ));
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Vary', 'Cookie', false);

        return $response;
    }
}
