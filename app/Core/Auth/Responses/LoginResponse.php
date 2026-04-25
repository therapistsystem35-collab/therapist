<?php

namespace App\Core\Auth\Responses;

use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * Redirect path after login or for authenticated users visiting /login.
     * - admin → /admin-dashboard
     * - therapist (physio type) → /physio-dashboard
     * - otherwise → null (caller should logout and redirect to /login).
     */
    public static function redirectPathForUser(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->role === 'admin') {
            return '/admin-dashboard';
        }
        if ($user->role === 'therapist' && $user->isTherapistType('physio')) {
            return '/physio-dashboard';
        }
        return null;
    }

    public function toResponse($request): Response
    {
        $user = $request->user();
        $path = self::redirectPathForUser($user);

        if ($path !== null) {
            return redirect($path);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('error', 'Your account does not have access to this application.');
    }
}
