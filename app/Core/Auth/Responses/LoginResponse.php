<?php

declare(strict_types=1);

namespace App\Core\Auth\Responses;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Services\DeviceDetectionService;
use App\Core\Auth\Services\LoginAttemptService;
use App\Core\Auth\Services\MaintenanceModeLoginService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Notifications\Events\Clinical\PatientPortalActivated;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Actions\RevokeGuardianAccessAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Core\Auth\Support\LoginRejection;
use App\Core\Auth\Support\SpaPanelCutover;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Http\Resources\Api\AuthUserResource;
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
     * Cutover off: Filament panel homes. Cutover on: `/app/{role}` (see SpaPanelCutover).
     */
    public static function redirectPathForUser(?User $user): ?string
    {
        if (! $user || ! $user->is_active) {
            return null;
        }

        $cutover = SpaPanelCutover::enabled();

        if ($user->role === UserRole::Admin && $user->isAdmin()) {
            return $cutover ? SpaPanelCutover::adminHome() : '/admin-dashboard';
        }

        if ($user->role === UserRole::Therapist && $user->isPhysioTherapist()) {
            if (TherapistSubscriptionGuard::isLockedOut($user)) {
                return TherapistSubscriptionGuard::subscriptionPath();
            }

            return $cutover ? SpaPanelCutover::physioHome() : '/physio-dashboard';
        }

        if ($user->role === UserRole::Patient && $user->isPatient()) {
            return $cutover ? SpaPanelCutover::patientHome() : '/patient-dashboard';
        }

        return null;
    }

    /**
     * React Router path (basename /app) after login. Always SPA-relative; JSON clients use this.
     */
    public static function spaHomeForUser(?User $user): ?string
    {
        if (! $user instanceof User || ! $user->is_active) {
            return null;
        }

        return match (true) {
            $user->role === UserRole::Admin && $user->isAdmin() => '/admin',
            $user->role === UserRole::Therapist && $user->isPhysioTherapist() => TherapistSubscriptionGuard::isLockedOut($user)
                ? '/physio/subscription'
                : '/physio',
            $user->role === UserRole::Patient && $user->isPatient() => '/patient',
            default => null,
        };
    }

    /**
     * Path prefixes the user may resume after login (SPA and/or Filament).
     *
     * @return list<string>
     */
    public static function intendedHomePrefixesForUser(?User $user): array
    {
        if (! $user instanceof User || ! $user->is_active) {
            return [];
        }

        $prefixes = [];

        if ($user->role === UserRole::Admin && $user->isAdmin()) {
            $prefixes[] = '/admin-dashboard';
            $prefixes[] = SpaPanelCutover::adminHome();
        } elseif ($user->role === UserRole::Therapist && $user->isPhysioTherapist()) {
            $prefixes[] = '/physio-dashboard';
            $prefixes[] = SpaPanelCutover::physioHome();
        } elseif ($user->role === UserRole::Patient && $user->isPatient()) {
            $prefixes[] = '/patient-dashboard';
            $prefixes[] = SpaPanelCutover::patientHome();
        }

        return $prefixes;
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
                    $request->session()->flash(
                        'login_lockout',
                        LoginAttemptService::flashDataForStatus($lockStatus)
                    );

                    return LoginRejection::abort(
                        $request,
                        $lockStatus['message'] ?? LoginAttemptService::genericFailureMessage(),
                        423,
                    );
                }
                LoginAttemptService::resetAttempts($loginKey);
            }
        }

        $user = $request->user();

        if ($user instanceof User) {
            $maintenanceLogin = app(MaintenanceModeLoginService::class);

            if (! $maintenanceLogin->canLogin((string) $user->email)) {
                return LoginRejection::abort($request, $maintenanceLogin->maintenanceBlockedMessage());
            }
        }

        if ($user instanceof User && ! $user->is_active) {
            return LoginRejection::abort(
                $request,
                'Your account is suspended. Contact your administrator.',
            );
        }

        if ($user && $user->isTherapist()) {
            $deviceResult = DeviceDetectionService::handle($user, $request);
            if ($deviceResult === 'max_devices') {
                return LoginRejection::abort(
                    $request,
                    'Maximum devices reached. Please logout from another device first.',
                    403,
                    withEmailInput: false,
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

        if ($path !== null && $user instanceof User) {
            if ($request->expectsJson()) {
                return response()->json([
                    'user' => AuthUserResource::make($user)->resolve(),
                    'home' => self::spaHomeForUser($user),
                ]);
            }

            return $this->redirectToIntendedOrHome($request, $user, $path);
        }

        return LoginRejection::abort(
            $request,
            'Your account does not have access to this application.',
        );
    }

    /**
     * Honour the URL the user originally asked for, but only when it lives under
     * their own home path(s) (a patient's saved /admin-dashboard URL must not 403).
     * After cutover, Filament deep links remain valid intended targets for Partial UI.
     */
    private function redirectToIntendedOrHome(Request $request, User $user, string $path): Response
    {
        $intended = $request->session()->get('url.intended');

        if (is_string($intended) && self::isUnderAnyHomePrefix($request, $intended, self::intendedHomePrefixesForUser($user))) {
            return redirect()->intended($path);
        }

        $request->session()->forget('url.intended');

        return redirect($path);
    }

    /**
     * @param  list<string>  $homes
     */
    private static function isUnderAnyHomePrefix(Request $request, string $url, array $homes): bool
    {
        $parts = parse_url($url);

        if ($parts === false) {
            return false;
        }

        if (isset($parts['host']) && $parts['host'] !== $request->getHost()) {
            return false;
        }

        $intendedPath = $parts['path'] ?? '';

        foreach ($homes as $home) {
            $prefix = rtrim($home, '/');
            if ($intendedPath === $prefix || str_starts_with($intendedPath, $prefix.'/')) {
                return true;
            }
        }

        return false;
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

            $this->revokeGuardianAccessOnPatientClaim($user, $claimedAt);

            app(PatientPortalService::class)
                ->promoteNotApplicableReportsAccessForPortalViewer((int) $user->id);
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
                'patient.guardian_access_ended_on_claim',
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
