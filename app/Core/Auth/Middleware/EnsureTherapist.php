<?php

namespace App\Core\Auth\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPhysioTherapist
{
    /**
     * Restrict panel access to users with role === 'therapist' and type === 'physio'.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isTherapistType('physio')) {
            abort(403, 'Access denied. Physio therapist access only.');
        }

        return $next($request);
    }
}
