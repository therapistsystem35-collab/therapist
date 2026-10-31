<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gates Batch J1 shadow public React preview routes.
 * Allowed when APP_ENV=local or config theralink.public_react_preview is true.
 */
final class EnsurePublicReactPreviewEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (bool) config('theralink.public_react_preview')
            || app()->environment('local');

        if (! $enabled) {
            abort(404);
        }

        return $next($request);
    }
}
