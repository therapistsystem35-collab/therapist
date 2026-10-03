<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApplySecurityHeaders
{
    /**
     * Pages that may ask the browser for the user's location. Only the
     * Settings page needs it, for the clinic map pin button; everything else
     * keeps geolocation fully disabled.
     */
    private const GEOLOCATION_ROUTES = ['filament.physio.pages.settings'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // A page may choose a stricter policy first (the booking pages send no-referrer, spec 15.4.8).
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->headers->set('Permissions-Policy', sprintf(
            'camera=(), microphone=(), geolocation=%s',
            $request->routeIs(...self::GEOLOCATION_ROUTES) ? '(self)' : '()',
        ));

        if (app()->isProduction() && $request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }
}
