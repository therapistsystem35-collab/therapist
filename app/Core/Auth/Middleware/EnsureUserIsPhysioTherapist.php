<?php

declare(strict_types=1);

namespace App\Core\Auth\Middleware;

use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')
                ->with('error', 'Your account is suspended. Contact your administrator.');
        }

        if (TherapistSubscriptionGuard::isExpired($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')
                ->with('error', TherapistSubscriptionGuard::blockedMessage());
        }

        return $next($request);
    }
}
