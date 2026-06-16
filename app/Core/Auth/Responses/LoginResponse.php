<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use App\Core\Auth\Services\DeviceDetectionService;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * Redirect path after login or for authenticated users visiting /login.
     * Therapist specialization lives on therapist_profiles; panel access is enforced by middleware.
     *
     * - admin    → /admin-dashboard
     * - therapist → /physio-dashboard (wrong specialization still yields 403 via Filament auth)
     * - patient  → /patient-dashboard
     */
    public static function redirectPathForUser(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->role === UserRole::Admin) {
            return '/admin-dashboard';
        }

        if ($user->role === UserRole::Therapist) {
            return '/physio-dashboard';
        }

        if ($user->role === UserRole::Patient) {
            return '/patient-dashboard';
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

        if ($user instanceof User) {
            $maintenanceLogin = app(MaintenanceModeLoginService::class);

            if (! $maintenanceLogin->canLogin((string) $user->email)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/login')
                    ->withInput($request->only('email'))
                    ->with('error', $maintenanceLogin->maintenanceBlockedMessage());
            }
        }

        if ($user instanceof User && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')
                ->withInput($request->only('email'))
                ->with('error', 'Your account is suspended. Contact your administrator.');
        }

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
