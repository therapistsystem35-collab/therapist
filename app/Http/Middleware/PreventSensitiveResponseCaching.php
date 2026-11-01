<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreventSensitiveResponseCaching
{
    private const STATIC_PATHS = [
        'build/*',
        'js/vendor/*',
        'css/*',
        'fonts/*',
        'Images/*',
        'favicon.ico',
        'favicon.svg',
        'apple-touch-icon.png',
        'robots.txt',
        'sitemap.xml',
    ];

    private const SENSITIVE_PREFIXES = [
        'admin-dashboard',
        'admin-dashboard/*',
        'physio-dashboard',
        'physio-dashboard/*',
        'patient-dashboard',
        'patient-dashboard/*',
        'physio-api',
        'physio-api/*',
        // React SPA (migration): /next host pages and the JSON API carry the same data as the panels.
        'next',
        'next/*',
        'api',
        'api/*',
        'livewire/update',
    ];

    private const AUTH_NOINDEX_PATHS = [
        'login',
        'forgot-password',
        'reset-password',
        'reset-password/*',
        'activate',
        'activate/*',
        'verify-reset-otp',
        'verify-reset-otp/*',
    ];

    private const PUBLIC_FORM_PATHS = [
        '*/home',
        '*/contact',
        'csrf-token',
    ];

    private const PUBLIC_MARKETING_CACHE_PATHS = [
        '*/about',
        '*/policies',
    ];

    private const SHORT_PUBLIC_CACHE_CONTROL = 'public, max-age=300, s-maxage=600, stale-while-revalidate=86400';

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (HttpResponseException $exception) {
            $response = $exception->getResponse();
        }

        return $this->applyToResponse($request, $response);
    }

    public function applyToResponse(Request $request, Response $response): Response
    {
        if ($this->isStaticPath($request)) {
            return $response;
        }

        if ($this->shouldUseShortPublicCache($request, $response)) {
            $response->headers->set('Cache-Control', self::SHORT_PUBLIC_CACHE_CONTROL);
            $response->headers->set('Vary', 'Cookie, Accept-Encoding');
            $response->headers->remove('Pragma');
            $response->headers->remove('Expires');

            return $response;
        }

        if ($this->shouldApplyNoStore($request)) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');

            if ($this->isAuthNoindexPath($request)) {
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            }

            return $response;
        }

        return $response;
    }

    public function shouldApplyNoStore(Request $request): bool
    {
        if ($this->isStaticPath($request)) {
            return false;
        }

        if ($request->is(self::SENSITIVE_PREFIXES)) {
            return true;
        }

        if ($this->isAuthNoindexPath($request)) {
            return true;
        }

        if ($request->user() !== null && $this->isPublicMarketingCachePath($request)) {
            return true;
        }

        if ($request->routeIs('public.home', 'contact.show', 'contact.store')) {
            return true;
        }

        if ($request->is(self::PUBLIC_FORM_PATHS)) {
            return true;
        }

        if ($request->is('logout')) {
            return true;
        }

        return false;
    }

    private function shouldUseShortPublicCache(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->user() !== null) {
            return false;
        }

        if (! $response->isSuccessful()) {
            return false;
        }

        return $request->routeIs('about', 'policies')
            || $request->is(self::PUBLIC_MARKETING_CACHE_PATHS);
    }

    private function isStaticPath(Request $request): bool
    {
        return $request->is(self::STATIC_PATHS);
    }

    private function isAuthNoindexPath(Request $request): bool
    {
        return $request->is(self::AUTH_NOINDEX_PATHS);
    }

    private function isPublicMarketingCachePath(Request $request): bool
    {
        return $request->routeIs('about', 'policies')
            || $request->is(self::PUBLIC_MARKETING_CACHE_PATHS);
    }
}
