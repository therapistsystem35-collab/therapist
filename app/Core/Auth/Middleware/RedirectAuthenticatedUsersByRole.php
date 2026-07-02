<?php

namespace App\Core\Auth\Middleware;

use App\Core\Auth\Responses\LoginResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * When an authenticated user with no valid dashboard role visits GET /login,
 * logout and redirect to /login with error. (Guest middleware already redirects
 * valid users to their dashboard; this handles the invalid-role case.)
 */
class RedirectAuthenticatedUsersByRole
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('web')->check()) {
            return $next($request);
        }

        // Only act on GET /login so we don't affect other Fortify routes.
        if (! ($request->isMethod('GET') && $request->path() === 'login')) {
            return $next($request);
        }

        $path = LoginResponse::redirectPathForUser($request->user());

        if ($path !== null) {
            return redirect($path);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('error', 'Your account does not have access to this application.');
    }
}
