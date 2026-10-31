<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Auth\Responses\LoginResponse;
use App\Core\Auth\Support\SpaPanelCutover;
use App\Domains\Users\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When SPA panel cutover is on, Filament panel *homes* redirect to React.
 * Deep Filament paths (e.g. /physio-dashboard/exercises) stay reachable.
 */
final class RedirectFilamentPanelHomeToSpa
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! SpaPanelCutover::enabled() || ! $request->isMethod('GET')) {
            return $next($request);
        }

        $path = trim($request->path(), '/');

        if (! in_array($path, SpaPanelCutover::filamentPanelRoots(), true)) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $home = LoginResponse::redirectPathForUser($user);

        if ($home === null) {
            return $next($request);
        }

        // Already on the SPA home equivalent — avoid bounce loops if misconfigured.
        if ($request->is(ltrim($home, '/'))) {
            return $next($request);
        }

        return redirect($home);
    }
}
