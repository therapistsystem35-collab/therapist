<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Services\DeviceDetectionService;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Auth\Support\LoginSpaResponse;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Notifications\Events\Clinical\PatientPortalActivated;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\RevokeGuardianAccessAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\AccountBookingCodeService;
use App\Domains\Settings\Services\MaintenanceModeService;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Http\RedirectResponse;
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
     * - therapist → /physio-dashboard (wrong specialization still yields 403 via the panel middleware)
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

                    return $this->finish(
                        $request,
                        redirect('/login')
                            ->withInput($request->only('email'))
                            ->with('error', $lockStatus['message'] ?? LoginAttemptService::genericFailureMessage()),
                        $lockStatus['message'] ?? LoginAttemptService::genericFailureMessage(),
                        LoginAttemptService::flashDataForStatus($lockStatus),
                    );
                }
                // Reset attempts on successful login
                LoginAttemptService::resetAttempts($loginKey);
            }
        }

        $user = $request->user();

        if ($user instanceof User) {
            $maintenance = app(MaintenanceModeService::class);

            if (! $maintenance->allowsUser($user)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->finish(
                    $request,
                    redirect('/login')
                        ->withInput($request->only('email'))
                        ->with('error', $maintenance->blockedMessage()),
                    $maintenance->blockedMessage(),
                );
            }
        }

        if ($user instanceof User && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->finish(
                $request,
                redirect('/login')
                    ->withInput($request->only('email'))
                    ->with('error', __('account.messages.account_suspended')),
                __('account.messages.account_suspended'),
            );
        }

        if ($user && $user->isTherapist()) {
            $deviceResult = DeviceDetectionService::handle($user, $request);
            if ($deviceResult === 'max_devices') {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $this->finish(
                    $request,
                    redirect('/login')->with('error', __('account.messages.max_devices')),
                    __('account.messages.max_devices'),
                );
            }
        }

        if ($user instanceof User) {
            $this->claimPortalAccountOnFirstLogin($user);

            if ($user->role === UserRole::Patient) {
                try {
                    app(PatientPortalService::class)
                        ->promoteNotApplicableReportsAccessForPortalViewer((int) $user->id);
                } catch (\Throwable) {
                    // Must never block the login redirect.
                }
            }
        }

        $path = self::redirectPathForUser($user);

        if ($path !== null) {
            return $this->finish($request, $this->redirectToIntendedOrHome($request, $path));
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->finish(
            $request,
            redirect('/login')->with('error', __('account.messages.no_app_access')),
            __('account.messages.no_app_access'),
        );
    }

    /**
     * A plain form post keeps the redirect. A JSON client (the React login page) gets the same outcome in the body:
     * `{redirect}` on success, or 422 `{message, lockout?}` for the session-error cases.
     *
     * @param  array<string, mixed>|null  $lockoutFlash
     */
    private function finish(Request $request, RedirectResponse $redirect, ?string $message = null, ?array $lockoutFlash = null): Response
    {
        if (! $request->expectsJson()) {
            return $redirect;
        }

        if ($message !== null) {
            return LoginSpaResponse::banner($message, LoginSpaResponse::lockoutFromFlash($lockoutFlash, $message));
        }

        return LoginSpaResponse::redirectTo($request, $redirect->getTargetUrl());
    }

    /**
     * Honour the URL the user originally asked for, but only when it lives under
     * their own home path (a patient's saved /admin-dashboard URL must not 403).
     */
    private function redirectToIntendedOrHome(Request $request, string $path): RedirectResponse
    {
        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && self::isUnderHomePath($request, $intended, $path)) {
            return redirect()->intended($path);
        }

        $request->session()->forget('url.intended');

        return redirect($path);
    }

    private static function isUnderHomePath(Request $request, string $url, string $path): bool
    {
        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        if (isset($parts['host']) && $parts['host'] !== $request->getHost()) {
            return false;
        }

        $intendedPath = $parts['path'] ?? '';
        $home = rtrim($path, '/');

        return $intendedPath === $home || str_starts_with($intendedPath, $home.'/');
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

            $auditLogService = app(AuditLogService::class);

            $auditLogService->log(
                AuditAction::PatientAccountClaimed,
                $user,
                (int) $user->id,
                ['account_claimed_at' => null],
                ['account_claimed_at' => $claimedAt->toIso8601String()],
            );

            $auditLogService->log(
                AuditAction::PatientPortalActivated,
                $user,
                (int) $user->id,
                ['account_claimed_at' => null],
                ['account_claimed_at' => $claimedAt->toIso8601String()],
            );

            // Patients set up by an admin with a password get their code here, only when they have none.
            $this->assignBookingCode($user);

            $this->notifyTherapistsPortalActivated($user);

            $this->revokeGuardianAccessOnPatientClaim($user, $claimedAt);

            app(PatientPortalService::class)
                ->promoteNotApplicableReportsAccessForPortalViewer((int) $user->id);
        } catch (\Throwable $exception) {
            $this->logFirstClaimSideEffectFailure($exception, $user);
        }
    }

    /**
     * Idempotent and race safe (AccountBookingCodeService::assignIfMissing). A missing BOOKING_CODE_HASH_KEY is
     * reported as critical (not silent) but never blocks the login: the account is already claimed at this point.
     * An admin regenerate creates the missing code.
     * The code itself is never logged.
     */
    private function assignBookingCode(User $user): void
    {
        try {
            app(AccountBookingCodeService::class)->assignIfMissing($user);
        } catch (\Throwable $exception) {
            $this->logFirstClaimSideEffectFailure($exception, $user);
        }
    }

    private function revokeGuardianAccessOnPatientClaim(
        User $patientUser,
        \Illuminate\Support\Carbon $claimedAt,
    ): void {
        try {
            app(RevokeGuardianAccessAction::class)->executeForPatientUser(
                $patientUser,
                (int) $patientUser->id,
                RevokeGuardianAccessAction::REASON_ACCOUNT_CLAIMED,
                AuditAction::PatientGuardianAccessEndedOnClaim,
                $claimedAt,
            );
        } catch (\Throwable $exception) {
            $this->logGuardianRevocationFailure($exception, $patientUser);
        }
    }

    private function logGuardianRevocationFailure(\Throwable $exception, User $patientUser): void
    {
        try {
            SystemErrorReporter::report(
                'patient.guardian_access_revocation_failed',
                'critical',
                array_merge(
                    LogRedactor::exceptionContext(
                        $exception,
                        request()?->fullUrl(),
                        (int) $patientUser->id,
                    ),
                    [
                        'patient_user_id' => (int) $patientUser->id,
                    ],
                ),
                $exception,
            );
        } catch (\Throwable) {
            // Logging failure must not block first login.
        }
    }

    private function logFirstClaimSideEffectFailure(\Throwable $exception, User $patientUser): void
    {
        try {
            SystemErrorReporter::report(
                'patient.first_login_side_effects_failed',
                'critical',
                array_merge(
                    LogRedactor::exceptionContext(
                        $exception,
                        request()?->fullUrl(),
                        (int) $patientUser->id,
                    ),
                    [
                        'patient_user_id' => (int) $patientUser->id,
                    ],
                ),
                $exception,
            );
        } catch (\Throwable) {
            // Logging failure must not block first login.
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

        $notificationService = app(NotificationService::class);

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
                    patientName: $patient?->fullName() ?? '',
                ));
            });
    }
}
