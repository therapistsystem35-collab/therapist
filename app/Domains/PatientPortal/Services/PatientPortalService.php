<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Symfony\Component\HttpFoundation\Response;

final class PatientPortalService implements IPatientPortalService
{
    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAuditLogService $auditLogService,
        private readonly PatientPortalActivationService $activationService,
        private readonly SendPatientActivationAction $sendActivationAction,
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

    public function activationContext(int $patientId): PatientPortalActivationContextData
    {
        return $this->activationService->buildContext(
            $this->repository->findWithUser($patientId),
        );
    }

    public function hasCompletedActivation(int $patientId): bool
    {
        $patient = $this->repository->findWithUser($patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return true;
        }

        return $this->activationService->hasCompletedActivation($patientUser);
    }

    public function sendActivationLink(int $patientId, string $phone, int $actorUserId): void
    {
        $this->repository->findWithUser($patientId);

        $this->sendActivationAction->execute(new SendPatientActivationData(
            patientId: $patientId,
            phone: $phone,
            actorUserId: $actorUserId,
        ));
    }
}
