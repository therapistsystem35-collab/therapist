<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public pages reached through a private link: the map and contact buttons of WhatsApp
 * appointment messages. Never indexed, no referrer leaves them (their URLs carry a secret),
 * never cached.
 *
 * With ApplySecurityHeaders, the only place that sets these headers.
 */
final class PrivatePageHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
