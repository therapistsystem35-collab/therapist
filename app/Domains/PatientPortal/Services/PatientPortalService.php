<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\Notifications\Events\Clinical\ReportsAccessRequested;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Models\Notification;
use App\Domains\PatientPortal\Actions\QueuePatientCaseReportEmailAction;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IPatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class PatientPortalService implements IPatientPortalService
{
    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAuditLogService $auditLogService,
        private readonly PatientPortalActivationService $activationService,
        private readonly SendPatientActivationAction $sendActivationAction,
        private readonly INotificationService $notificationService,
        private readonly QueuePatientCaseReportEmailAction $queueCaseReportEmail,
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

        $patient->injuries()
            ->where('status', 'closed')
            ->whereNotNull('report_generated_at')
            ->whereNull('report_emailed_at')
            ->get()
            ->each(function ($injury): void {
                $this->queueCaseReportEmail->execute($injury, 'reports_access_approved');
            });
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

    public function resolvePortalAccessBadge(int $patientId): PortalAccessBadge
    {
        $patient = $this->repository->findWithUser($patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return PortalAccessBadge::NotActivated;
        }

        return $this->activationService->resolvePortalAccessBadge($patientUser);
    }

    public function activationTargetHasClaimedAccount(int $patientId): bool
    {
        $patient = $this->repository->findWithUser($patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return true;
        }

        return $this->activationService->activationTargetHasClaimedAccount($patientUser);
    }

    public function sendActivationLink(int $patientId, string $phone, int $actorUserId): bool
    {
        $patient = $this->repository->findWithUser($patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return false;
        }

        if ($this->activationService->activationTargetHasClaimedAccount($patientUser)) {
            return false;
        }

        $this->sendActivationAction->execute(new SendPatientActivationData(
            patientId: $patientId,
            phone: $phone,
            actorUserId: $actorUserId,
        ));

        return true;
    }

    public function promoteNotApplicableReportsAccessForPortalViewer(int $viewerUserId): void
    {
        $clinicalUserIds = collect([$viewerUserId]);

        $wardUserIds = Patient::query()
            ->whereIn('id', GuardianPatient::query()
                ->active()
                ->where('guardian_user_id', $viewerUserId)
                ->pluck('patient_id'))
            ->pluck('user_id');

        $clinicalUserIds
            ->merge($wardUserIds)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->each(function (int $clinicalUserId): void {
                $this->promoteNotApplicableForClaimedUser($clinicalUserId);
            });
    }

    private function promoteNotApplicableForClaimedUser(int $clinicalUserId): void
    {
        $user = User::query()->find($clinicalUserId);

        if ($user === null || ! $user->hasClaimedAccount()) {
            return;
        }

        Patient::query()
            ->where('user_id', $clinicalUserId)
            ->where('reports_access_status', PatientReportsAccessStatus::NotApplicable->value)
            ->with('user')
            ->get()
            ->each(function (Patient $patient): void {
                $patient->forceFill([
                    'reports_access_status' => PatientReportsAccessStatus::Pending->value,
                    'pending_since' => now(),
                ])->save();

                $this->notifyReportsAccessRequested($patient);
            });
    }

    public function resendReportsAccessRequest(int $patientId, int $therapistUserId): bool
    {
        $patient = $this->repository->findWithUser($patientId);

        abort_unless((int) $patient->therapist_id === $therapistUserId, Response::HTTP_FORBIDDEN);

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Declined) {
            return false;
        }

        $patientUser = $patient->user;

        if ($patientUser === null || ! $patientUser->hasClaimedAccount()) {
            return false;
        }

        $patient->forceFill([
            'reports_access_status' => PatientReportsAccessStatus::Pending->value,
            'pending_since' => now(),
        ])->save();

        $this->auditLogService->log('patient.reports_access_resent', $patient);

        $this->notifyReportsAccessRequested($patient);

        Notification::query()->create([
            'from_user_id' => $therapistUserId,
            'to_user_id'   => (int) $patientUser->id,
            'title'        => 'Reports access request',
            'message'      => 'Your therapist has requested access to share reports with you.',
            'type'         => 'reports_access_request',
            'status'       => 'unread',
        ]);

        return true;
    }

    private function notifyReportsAccessRequested(Patient $patient): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $patient->loadMissing('user');

        $therapistUserId = (int) $patient->therapist_id;

        $this->notificationService->notify(new ReportsAccessRequested(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: PatientPresenter::fullName($patient),
        ));
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
