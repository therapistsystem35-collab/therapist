<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPatient
{
    /**
     * Restrict the patient panel to users with role === 'patient'.
     * Inactive patients are redirected to the central login page.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPatient()) {
            abort(403, 'Access denied. Patient access only.');
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')
                ->with('error', 'Your account is inactive. Please contact your therapist.');
        }

        return $next($request);
    }
}
