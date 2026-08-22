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
        'livewire/update',
    ];

    private const PUBLIC_FORM_PATHS = [
        '*/home',
        '*/contact',
        'csrf-token',
    ];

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
        if (! $this->shouldApply($request)) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }

    public function shouldApply(Request $request): bool
    {
        if ($this->isStaticPath($request)) {
            return false;
        }

        if ($request->is(self::SENSITIVE_PREFIXES)) {
            return true;
        }

        if ($request->routeIs('public.home', 'contact.show', 'contact.store')) {
            return true;
        }

        if ($request->is(self::PUBLIC_FORM_PATHS)) {
            return true;
        }

        if ($request->isMethod('POST') && $request->is('login')) {
            return true;
        }

        if ($request->is('login') && $request->user() !== null) {
            return true;
        }

        if ($request->is('logout')) {
            return true;
        }

        return false;
    }

    private function isStaticPath(Request $request): bool
    {
        return $request->is(self::STATIC_PATHS);
    }
}
