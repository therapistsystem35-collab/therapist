<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\Automation\Actions\SendPatientActivationSmsAction;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Support\PortalPasswordGenerator;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class PatientPortalService implements IPatientPortalService
{
    private const int MAX_RESENDS_PER_HOUR = 3;

    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAuditLogService $auditLogService,
        private readonly SendPatientActivationSmsAction $smsAction,
    ) {}

    public function approveReportsAccess(int $patientId, int $userId): void
    {
        $patient = $this->repository->findWithUser($patientId);

        abort_unless($this->repository->userOwnsPatient($userId, $patientId), Response::HTTP_FORBIDDEN);

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Pending) {
            return;
        }

        $patient->forceFill([
            'reports_access_status' => PatientReportsAccessStatus::Approved->value,
        ])->save();

        $this->auditLogService->log('patient.reports_access_approved', $patient);
    }

    public function declineReportsAccess(int $patientId, int $userId): void
    {
        $patient = $this->repository->findWithUser($patientId);

        abort_unless($this->repository->userOwnsPatient($userId, $patientId), Response::HTTP_FORBIDDEN);

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Pending) {
            return;
        }

        $patient->forceFill([
            'reports_access_status' => PatientReportsAccessStatus::Declined->value,
        ])->save();

        $this->auditLogService->log('patient.reports_access_declined', $patient);
    }

    public function enablePortalAccess(int $patientId, int $adminUserId): void
    {
        $adminUser = User::query()->findOrFail($adminUserId);
        abort_unless($adminUser->role === UserRole::Admin, Response::HTTP_FORBIDDEN);

        $patient = $this->repository->findWithUser($patientId);
        $user = $patient->user;

        if ($user === null) {
            return;
        }

        // Idempotent — do not re-stamp if patient has already logged in.
        if ((bool) $user->account_activated) {
            return;
        }

        $user->forceFill(['portal_enabled_at' => now()])->save();

        $this->auditLogService->log(
            'patient.portal_access_enabled',
            $patient,
            $adminUserId,
            [],
            ['patient_id' => $patientId, 'admin_user_id' => $adminUserId],
        );
    }

    public function resendActivation(int $patientId, int $adminUserId): void
    {
        $adminUser = User::query()->findOrFail($adminUserId);
        abort_unless($adminUser->role === UserRole::Admin, Response::HTTP_FORBIDDEN);

        $patient = $this->repository->findWithUser($patientId);
        $user = $patient->user;

        if ($user === null) {
            return;
        }

        // Only callable when portal is not yet activated.
        if ((bool) $user->account_activated) {
            return;
        }

        $rateLimitKey = 'portal-activation:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_RESENDS_PER_HOUR)) {
            throw new ActivationRateLimitException(
                'Too many activation messages sent. Try again in an hour.'
            );
        }

        RateLimiter::hit($rateLimitKey, 3600);

        $plainPassword = PortalPasswordGenerator::generate();

        $user->forceFill([
            'password'             => Hash::make($plainPassword),
            'portal_enabled_at'    => now(),
            'is_temporary_password' => true,
        ])->save();

        $this->smsAction->execute($user, $plainPassword);

        $this->auditLogService->log(
            'patient.portal_activation_resent',
            $patient,
            $adminUserId,
            [],
            ['patient_id' => $patientId, 'admin_user_id' => $adminUserId],
        );
    }
}
