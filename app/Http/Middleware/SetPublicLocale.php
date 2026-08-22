<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class SetPublicLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = PublicLocale::normalize((string) $request->route('locale'));

        if ((string) $request->route('locale') !== $locale) {
            abort(404);
        }

        App::setLocale($locale);

        view()->share([
            'locale' => $locale,
            'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);

        $response = $next($request);

        $cookie = PublicLocale::cookieAttributes($locale);
        Cookie::queue(Cookie::make(
            $cookie['name'],
            $cookie['value'],
            $cookie['minutes'],
            $cookie['path'],
            $cookie['domain'],
            $cookie['secure'],
            $cookie['httpOnly'],
            $cookie['raw'],
            $cookie['sameSite'],
        ));

        if ($response instanceof Response) {
            $response->headers->set('Vary', 'Cookie', false);
        }

        return $response;
    }
}
