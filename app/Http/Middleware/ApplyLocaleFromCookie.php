<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Users\Models\User;
use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * The tl_locale cookie locale applies to guests, signed-in therapists and signed-in patients (en when
 * the cookie is absent or invalid). Admins always get the default locale, set explicitly so a locale left by an
 * earlier request in the same process cannot leak.
 *
 * Registered on the `web` and `api` groups (bootstrap/app.php), so every panel page and /api request gets it.
 * It runs before auth:sanctum, so the user comes from the default session guard (web session or actingAs, refreshed
 * per request), falling back to the sanctum guard for /api token requests. The sanctum guard alone is not used first
 * because its RequestGuard caches the user across requests in the same process.
 */
final class ApplyLocaleFromCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? $request->user('sanctum');

        if (! $user instanceof User || $user->isTherapist() || $user->isPatient()) {
            App::setLocale(PublicLocale::fromCookie($request));
        } else {
            App::setLocale(PublicLocale::DEFAULT);
        }

        return $next($request);
    }
}
