<?php

namespace App\Core\Auth\Responses;

use App\Core\Auth\Services\DeviceDetectionService;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * Redirect path after login or for authenticated users visiting /login.
     * Therapist specialization lives on therapist_profiles; panel access is enforced by middleware.
     *
     * - admin → /admin-dashboard
     * - therapist → /physio-dashboard (EnsureUserIsPhysioTherapist may still return 403 until profile fits)
     * - patient → null until a patient dashboard route exists
     */
    public static function redirectPathForUser(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->role === 'admin') {
            return '/admin-dashboard';
        }
        if ($user->role === 'therapist') {
            return '/physio-dashboard';
        }

        return null;
    }

    public function toResponse($request): Response
    {
        // Check if account is blocked or locked
        $loginUser = \App\Domains\Users\Models\User::where('email', $request->input('email', ''))->first();
        if ($loginUser) {
            $lockStatus = \App\Core\Auth\Services\LoginAttemptService::isLocked($loginUser->email);
            if ($lockStatus['locked']) {
                \Illuminate\Support\Facades\Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect('/login')
                    ->withInput($request->only('email'))
                    ->with('error', $lockStatus['message'])
                    ->with('locked_until', $lockStatus['locked_until']?->timestamp);
            }
            // Reset attempts on successful login
            \App\Core\Auth\Services\LoginAttemptService::resetAttempts($loginUser->email);
        }

        $user = $request->user();

        if ($user && $user->isTherapist()) {
            $deviceResult = DeviceDetectionService::handle($user, $request);
            if ($deviceResult === 'max_devices') {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect('/login')->with('error', 'Maximum devices reached. Please logout from another device first.');
            }
        }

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
