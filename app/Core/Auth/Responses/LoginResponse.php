<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use App\Core\Auth\Services\DeviceDetectionService;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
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

        // First-login activation flip for patients who have never logged in.
        if ($user instanceof User && $user->role === UserRole::Patient && ! $user->account_activated) {
            $this->activatePatientOnFirstLogin($user, $request);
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

    /**
     * Flip account_activated on the patient's first successful login.
     * Also flips any not_applicable reports_access_status rows that belong
     * to non-first therapist relationships to pending (Task 6 hook).
     */
    private function activatePatientOnFirstLogin(User $user, \Illuminate\Http\Request $request): void
    {
        try {
            $user->forceFill([
                'account_activated' => true,
                'activated_at' => now(),
            ])->save();

            // Flip not_applicable → pending for all non-first relationships.
            // "Non-first" = any patients row beyond the one with the lowest id
            // for this user_id.
            $firstPatientId = Patient::query()
                ->where('user_id', $user->id)
                ->orderBy('id')
                ->value('id');

            if ($firstPatientId !== null) {
                Patient::query()
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $firstPatientId)
                    ->where('reports_access_status', PatientReportsAccessStatus::NotApplicable->value)
                    ->update([
                        'reports_access_status' => PatientReportsAccessStatus::Pending->value,
                        'pending_since' => now(),
                    ]);
            }

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'patient.portal_activated',
                'entity_type' => User::class,
                'entity_id' => $user->id,
                'old_values' => ['account_activated' => false],
                'new_values' => ['account_activated' => true],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            // Session flash used for one-time welcome; persistent banner
            // driven by is_temporary_password column (set at patient-creation time).
            if ($user->is_temporary_password) {
                $request->session()->flash(
                    'portal_welcome',
                    'Welcome — you are using a temporary password. Change it in Account Settings.',
                );
            }
        } catch (\Throwable) {
            // Activation flip must never block the login redirect.
        }
    }
}
