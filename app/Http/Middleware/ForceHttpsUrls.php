<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces generated URLs to HTTPS when the incoming request is secure or production-bound.
 */
final class ForceHttpsUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->getScheme() === 'https'
            || $request->secure()
            || $request->header('X-Forwarded-Proto') === 'https'
            || app()->environment('production')) {
            URL::forceScheme('https');
        }

        return $next($request);
    }
}
