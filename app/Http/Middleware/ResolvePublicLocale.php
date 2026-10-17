<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolvePublicLocale
{
    /** @var array<string, string> */
    private const LOCALE_LESS_PATHS = [
        '' => '/home',
        'home' => '/home',
        'about' => '/about',
        'contact' => '/contact',
        'policies' => '/policies',
        'blog' => '/blog',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldResolve($request)) {
            return $next($request);
        }

        $locale = PublicLocale::fromCookie($request);
        $path = trim($request->path(), '/');
        $suffix = str_starts_with($path, 'blog/') ? '/'.$path : (self::LOCALE_LESS_PATHS[$path] ?? self::LOCALE_LESS_PATHS['']);
        $target = '/'.$locale.$suffix;

        if ($request->getQueryString() !== null) {
            $target .= '?'.$request->getQueryString();
        }

        $status = $request->isMethodSafe() ? Response::HTTP_FOUND : Response::HTTP_TEMPORARY_REDIRECT;

        return redirect($target, $status)
            ->header('Vary', 'Cookie');
    }

    private function shouldResolve(Request $request): bool
    {
        if ($this->isPanelOrApiPath($request)) {
            return false;
        }

        $path = trim($request->path(), '/');

        if (! array_key_exists($path, self::LOCALE_LESS_PATHS) && ! preg_match('#^blog/[^/]+$#', $path)) {
            return false;
        }

        $firstSegment = explode('/', $path)[0];

        return ! PublicLocale::isSupported($firstSegment);
    }

    private function isPanelOrApiPath(Request $request): bool
    {
        return $request->is([
            'admin-dashboard',
            'admin-dashboard/*',
            'physio-dashboard',
            'physio-dashboard/*',
            'patient-dashboard',
            'patient-dashboard/*',
            'admin-api',
            'admin-api/*',
            'physio-api',
            'physio-api/*',
            'livewire/*',
        ]);
    }
}
