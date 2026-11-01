<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public booking stays a normal redirect for browsers. A JSON client (the React flow at /next/book)
 * gets the same target as `{redirect}` so it can move to the next step without leaving the SPA.
 */
final class BookingJsonRedirect
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->expectsJson() || ! $response instanceof RedirectResponse) {
            return $response;
        }

        $target = $response->getTargetUrl();
        $host = parse_url($target, PHP_URL_HOST);
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $external = is_string($host) && $host !== '' && $host !== $request->getHost() && $host !== $appHost;

        if ($external) {
            return new JsonResponse(['redirect' => $target, 'external' => true]);
        }

        $path = parse_url($target, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';
        $query = parse_url($target, PHP_URL_QUERY);

        return new JsonResponse([
            'redirect' => $path.(is_string($query) && $query !== '' ? '?'.$query : ''),
        ], $response->getStatusCode() === 301 ? 301 : 200);
    }
}
