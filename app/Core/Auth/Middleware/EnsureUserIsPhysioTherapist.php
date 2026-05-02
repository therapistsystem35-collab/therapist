<?php

namespace App\Core\Auth\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPhysioTherapist
{
    /**
     * Restrict panel to therapists whose profile type is Physical Therapist.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPhysioTherapist()) {
            abort(403, 'Access denied. Physio therapist access only.');
        }

        return $next($request);
    }
}
