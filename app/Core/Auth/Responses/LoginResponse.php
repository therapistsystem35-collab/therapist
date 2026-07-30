<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Core\Auth\Services\DeviceDetectionService;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Domains\Notifications\Events\Clinical\PatientPortalActivated;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Therapists\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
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
        if (! $user || ! $user->is_active) {
            return null;
        }

        if ($user->role === UserRole::Admin && $user->isAdmin()) {
            return '/admin-dashboard';
        }

        if ($user->role === UserRole::Therapist && $user->isPhysioTherapist()) {
            if (TherapistSubscriptionGuard::isLockedOut($user)) {
                return TherapistSubscriptionGuard::subscriptionPath();
            }

            return '/physio-dashboard';
        }

        if ($user->role === UserRole::Patient && $user->isPatient()) {
            return '/patient-dashboard';
        }

        return null;
    }

    public function toResponse($request): Response
    {
        // Prefer the authenticated user so phone-based logins still hit lock/
        // reset logic (request "email" field may contain a phone number).
        $loginUser = $request->user();
        if ($loginUser instanceof User) {
            $loginKey = LoginAttemptService::loginKeyForUser($loginUser);
            if ($loginKey !== '') {
                $lockStatus = LoginAttemptService::isLocked($loginKey);
                if ($lockStatus['locked']) {
                    \Illuminate\Support\Facades\Auth::guard('web')->logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    $request->session()->flash(
                        'login_lockout',
                        LoginAttemptService::flashDataForStatus($lockStatus)
                    );

                    return redirect('/login')
                        ->withInput($request->only('email'))
                        ->with('error', $lockStatus['message'] ?? LoginAttemptService::genericFailureMessage());
                }
                // Reset attempts on successful login
                LoginAttemptService::resetAttempts($loginKey);
            }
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

        if ($user instanceof User) {
            $this->claimPortalAccountOnFirstLogin($user);

            if ($user->role === UserRole::Patient) {
                try {
                    app(IPatientPortalService::class)
                        ->promoteNotApplicableReportsAccessForPortalViewer((int) $user->id);
                } catch (\Throwable) {
                    // Must never block the login redirect.
                }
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

    /**
     * First successful login: stamp account_claimed_at for any role.
     * Patient-only side effects (reports access, guardian removal) run when role=patient.
     */
    private function claimPortalAccountOnFirstLogin(User $user): void
    {
        try {
            $claimedAt = now();

            $affected = User::query()
                ->whereKey($user->id)
                ->whereNull('account_claimed_at')
                ->update(['account_claimed_at' => $claimedAt]);

            if ($affected !== 1) {
                return;
            }

            $user->account_claimed_at = $claimedAt;

            if (! $user->isPatient()) {
                return;
            }

            $auditLogService = app(IAuditLogService::class);

            $auditLogService->log(
                'patient.account_claimed',
                $user,
                (int) $user->id,
                ['account_claimed_at' => null],
                ['account_claimed_at' => $claimedAt->toIso8601String()],
            );

            $auditLogService->log(
                'patient.portal_activated',
                $user,
                (int) $user->id,
                ['account_claimed_at' => null],
                ['account_claimed_at' => $claimedAt->toIso8601String()],
            );

            $this->notifyTherapistsPortalActivated($user);

            $this->revokeGuardianSessionsOnPatientClaim($user);

            $this->endGuardianAccessOnChildClaim($user, $claimedAt, $auditLogService);

            app(IPatientPortalService::class)
                ->promoteNotApplicableReportsAccessForPortalViewer((int) $user->id);
        } catch (\Throwable) {
            // First-claim side effects must never block the login redirect.
        }
    }

    private function endGuardianAccessOnChildClaim(
        User $user,
        \Illuminate\Support\Carbon $claimedAt,
        IAuditLogService $auditLogService,
    ): void {
        $patientIds = Patient::query()
            ->where('user_id', $user->id)
            ->pluck('id');

        if ($patientIds->isEmpty()) {
            return;
        }

        $guardianLinks = GuardianPatient::query()
            ->whereIn('patient_id', $patientIds)
            ->get();

        foreach ($guardianLinks as $link) {
            $auditLogService->log(
                'patient.guardian_access_ended_on_claim',
                $user,
                (int) $user->id,
                [
                    'guardian_user_id' => (int) $link->guardian_user_id,
                    'patient_id' => (int) $link->patient_id,
                    'relationship' => $link->relationship,
                ],
                ['account_claimed_at' => $claimedAt->toIso8601String()],
            );
        }

        if ($guardianLinks->isNotEmpty()) {
            GuardianPatient::query()
                ->whereIn('patient_id', $patientIds)
                ->delete();
        }
    }

    private function revokeGuardianSessionsOnPatientClaim(User $patientUser): void
    {
        $patientIds = Patient::query()
            ->where('user_id', $patientUser->id)
            ->pluck('id');

        if ($patientIds->isEmpty()) {
            return;
        }

        $guardianUserIds = GuardianPatient::query()
            ->whereIn('patient_id', $patientIds)
            ->pluck('guardian_user_id');

        $transferredGuardianIds = AuditLog::query()
            ->where('action', 'patient.guardian_portal_access_transferred')
            ->where('entity_type', (new Patient)->getMorphClass())
            ->whereIn('entity_id', $patientIds)
            ->get()
            ->map(static fn (AuditLog $log): ?int => isset($log->old_values['guardian_user_id'])
                ? (int) $log->old_values['guardian_user_id']
                : null)
            ->filter();

        $guardianUserIds = $guardianUserIds
            ->merge($transferredGuardianIds)
            ->unique()
            ->filter(static fn (mixed $id): bool => $id !== null && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id);

        if ($guardianUserIds->isEmpty()) {
            return;
        }

        $revokeAction = app(RevokeUserSessionsAction::class);

        foreach ($guardianUserIds as $guardianUserId) {
            $guardian = User::query()->find($guardianUserId);

            if ($guardian === null) {
                continue;
            }

            $revokeAction->execute($guardian, rotateRememberToken: true);
        }
    }

    private function notifyTherapistsPortalActivated(User $patientUser): void
    {
        $fromUserId = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        if ($fromUserId === null) {
            return;
        }

        $notificationService = app(INotificationService::class);

        Patient::query()
            ->where('user_id', $patientUser->id)
            ->with('user')
            ->get()
            ->each(function (Patient $patient) use ($notificationService, $fromUserId): void {
                $therapistUserId = (int) $patient->therapist_id;

                if ($therapistUserId === 0) {
                    return;
                }

                $notificationService->notify(new PatientPortalActivated(
                    therapistUserId: $therapistUserId,
                    fromUserId: (int) $fromUserId,
                    patientName: $patient->fullName(),
                ));
            });
    }
}
