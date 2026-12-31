<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Support\RequestMemo;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Notifications\Events\Clinical\ReportsAccessRequested;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PatientPortal\Actions\QueuePatientCaseReportEmailAction;
use App\Domains\PatientPortal\DTO\PatientActivationFlagsData;
use App\Domains\PatientPortal\DTO\PatientHomeData;
use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Support\PatientPanelTheme;
use App\Domains\PatientPortal\Support\ReportsAccessCountdown;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientDocumentService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;
use App\Domains\Users\Services\UserAccountStatusService;
use App\Domains\Users\Support\SystemActor;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

final class PatientPortalService
{
    public function __construct(
        private readonly PatientPortalRepository $repository,
        private readonly PatientDocumentService $patientDocumentService,
        private readonly AuditLogService $auditLogService,
        private readonly PatientPortalActivationService $activationService,
        private readonly AccountActivationService $accountActivationService,
        private readonly NotificationService $notificationService,
        private readonly QueuePatientCaseReportEmailAction $queueCaseReportEmail,
        private readonly UserAccountStatusService $accountStatus,
    ) {}

    /**
     * @return EloquentCollection<int, Patient>
     */
    public function listVisiblePatientsForViewer(int $viewerUserId): EloquentCollection
    {
        return $this->repository->listVisiblePatientsForViewer($viewerUserId);
    }

    public function findPatientWithUser(int $patientId): Patient
    {
        return $this->repository->findWithUser($patientId);
    }

    public function findPatientById(int $patientId): ?Patient
    {
        return $this->repository->findPatientById($patientId);
    }

    public function findPatientForPortalDetail(int $patientId): Patient
    {
        return $this->repository->findPatientForPortalDetail($patientId);
    }

    public function findPatientForTherapistDetail(int $patientId): Patient
    {
        return $this->repository->findPatientForTherapistDetail($patientId);
    }

    public function findPatientForInjuryRelationship(int $clinicalUserId, int $therapistUserId): ?Patient
    {
        return $this->repository->findPatientForInjuryRelationship($clinicalUserId, $therapistUserId);
    }

    public function findInjuryById(int $injuryId): ?Injury
    {
        return $this->repository->findInjuryById($injuryId);
    }

    public function findInjuryForPortalCaseDetail(int $injuryId): Injury
    {
        return $this->repository->findInjuryForPortalCaseDetail($injuryId);
    }

    public function findSessionWithInjury(int $sessionId): ?WorkoutSession
    {
        return $this->repository->findSessionWithInjury($sessionId);
    }

    public function findSessionForPortalExercisesModal(int $sessionId, int $injuryId): ?WorkoutSession
    {
        return $this->repository->findSessionForPortalExercisesModal($sessionId, $injuryId);
    }

    public function findActiveGuardianLink(int $guardianUserId, int $patientId): ?GuardianPatient
    {
        return $this->repository->findActiveGuardianLink($guardianUserId, $patientId);
    }

    /**
     * Patient relationship ids with at least one open (active) injury for that therapist.
     *
     * @param  EloquentCollection<int, Patient>|Collection<int, Patient>  $patients
     * @return list<int>
     */
    public function activeRelationshipPatientIds(EloquentCollection|Collection $patients): array
    {
        if ($patients->isEmpty()) {
            return [];
        }

        $pairs = $patients
            ->filter(fn (Patient $patient): bool => $patient->therapist !== null)
            ->map(fn (Patient $patient): array => [
                'patient_id' => (int) $patient->id,
                'user_id' => (int) $patient->user_id,
                'therapist_user_id' => (int) $patient->therapist->id,
            ])
            ->values()
            ->all();

        if ($pairs === []) {
            return [];
        }

        $activeKeys = $this->repository->activeInjuryPairKeys($pairs)->flip();

        return collect($pairs)
            ->filter(fn (array $pair): bool => $activeKeys->has($pair['user_id'].'|'.$pair['therapist_user_id']))
            ->pluck('patient_id')
            ->values()
            ->all();
    }

    /**
     * @param  EloquentCollection<int, Patient>|Collection<int, Patient>  $patients
     */
    public function totalFilesCountForPatients(EloquentCollection|Collection $patients): int
    {
        $userIds = $patients
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->patientDocumentService->countForUserIds($userIds);
    }

    /**
     * @param  EloquentCollection<int, Patient>|Collection<int, Patient>  $patients
     * @return Collection<int, array{notice: Notification, patient: Patient}>
     */
    public function pendingCareTeamNoticesForPatients(
        EloquentCollection|Collection $patients,
        int $viewerUserId,
    ): Collection {
        if ($patients->isEmpty()) {
            return collect();
        }

        $recipientUserIds = $patients
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->push($viewerUserId)
            ->unique()
            ->values()
            ->all();

        return $this->repository->unreadTherapistLinkedNoticesForUsers($recipientUserIds)
            ->map(function (Notification $notice) use ($patients): ?array {
                $patient = $patients->first(
                    fn (Patient $row): bool => (int) $row->therapist?->id === (int) $notice->from_user_id,
                );

                if ($patient === null || $patient->care_team_notice_dismissed_at !== null) {
                    return null;
                }

                return [
                    'notice' => $notice,
                    'patient' => $patient,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  EloquentCollection<int, Patient>|Collection<int, Patient>  $patients
     * @return array<int, int> keyed by patient id
     */
    public function injuryCountsByPatientId(EloquentCollection|Collection $patients): array
    {
        if ($patients->isEmpty()) {
            return [];
        }

        $pairs = $patients->map(fn (Patient $p): array => [
            'patient_id' => (int) $p->id,
            'user_id' => (int) $p->user_id,
            'therapist_id' => (int) $p->therapist_id,
        ])->values()->all();

        $counts = $this->repository->injuryCountsByUserTherapistPairs(
            array_map(
                static fn (array $pair): array => [
                    'user_id' => $pair['user_id'],
                    'therapist_id' => $pair['therapist_id'],
                ],
                $pairs,
            ),
        );

        return collect($pairs)->mapWithKeys(fn (array $pair): array => [
            $pair['patient_id'] => (int) ($counts->get($pair['user_id'].'|'.$pair['therapist_id'])?->cnt ?? 0),
        ])->all();
    }

    public function dismissCareTeamNotice(int $patientId, int $actorUserId): void
    {
        abort_unless($this->repository->userOwnsPatient($actorUserId, $patientId), Response::HTTP_FORBIDDEN);

        $this->repository->dismissCareTeamNoticeIfUnset($patientId, now());
    }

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

        RequestMemo::forget('patient.findForTherapist.'.$patientId.'.'.(int) $patient->therapist_id);

        $this->auditLogService->log(AuditAction::PatientReportsAccessApproved, $patient);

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

        RequestMemo::forget('patient.findForTherapist.'.$patientId.'.'.(int) $patient->therapist_id);

        $this->auditLogService->log(AuditAction::PatientReportsAccessDeclined, $patient);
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

    /** Nothing to offer once the patient (or the guardian holding the phone) has claimed the account. */
    public function physioActivationFlags(Patient $patient): PatientActivationFlagsData
    {
        // The patient comes in with its user loaded: read both from it, not again by id.
        if ($patient->user === null || $this->activationService->activationTargetHasClaimedAccount($patient->user)) {
            return new PatientActivationFlagsData(canSend: false, canResend: false, phone: '');
        }

        $context = $this->activationService->buildContext($patient);
        $target = $this->accountActivationService->resolveActivationTargetUser($patient->user);
        $pending = $this->accountStatus->canReceiveActivationResend($target);

        return new PatientActivationFlagsData(
            canSend: $context->showSection && trim($context->phone) !== '' && ! $pending,
            canResend: trim((string) ($target->phone ?? '')) !== '' && $pending,
            phone: $context->phone,
        );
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

        $this->accountActivationService->sendPatientActivation(
            $patientId,
            $phone,
            $actorUserId,
        );

        return true;
    }

    public function home(int $viewerUserId): PatientHomeData
    {
        $visible = $this->listVisiblePatientsForViewer($viewerUserId);
        $visible->loadMissing(['user', 'therapist.therapistProfile']);

        $countdowns = [];
        foreach ($visible as $patient) {
            if ($patient->reports_access_status !== PatientReportsAccessStatus::Pending) {
                continue;
            }

            // The viewer's own file needs no lookup; a guardian's still goes through userOwnsPatient.
            $countdowns[(int) $patient->id] = $patient->pending_since !== null
                && ((int) $patient->user_id === $viewerUserId || $this->repository->userOwnsPatient($viewerUserId, (int) $patient->id))
                ? ReportsAccessCountdown::label($patient->pending_since)
                : null;
        }

        return new PatientHomeData(
            visible: $visible,
            activeIds: $this->activeRelationshipPatientIds($visible),
            caseCounts: $this->injuryCountsByPatientId($visible),
            countdowns: $countdowns,
            notices: $this->pendingCareTeamNoticesForPatients($visible, $viewerUserId),
            files: $this->totalFilesCountForPatients($visible),
            latestExercises: $visible
                ->filter(static fn (Patient $file) => $file->reports_access_status === PatientReportsAccessStatus::Approved)
                ->mapWithKeys(fn (Patient $file) => [$file->id => $this->repository->latestExerciseSession($file)])
                ->all(),
        );
    }

    /** Saves the theme on the user's own patients row; null when they have none. Answers the theme read back. */
    public function savePanelTheme(User $user, string $theme): ?string
    {
        $patient = $user->patient()->first();

        if ($patient === null) {
            return null;
        }

        $patient->forceFill(['panel_theme' => PatientPanelTheme::stored($theme)])->save();

        return PatientPanelTheme::preference((string) $patient->panel_theme);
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

        RequestMemo::forget('patient.findForTherapist.'.$patientId.'.'.$therapistUserId);

        $this->auditLogService->log(AuditAction::PatientReportsAccessResent, $patient);

        $this->notifyReportsAccessRequested($patient);

        Notification::query()->create([
            'from_user_id' => $therapistUserId,
            'to_user_id' => (int) $patientUser->id,
            'title' => 'Reports access request',
            'message' => 'Your therapist has requested access to share reports with you.',
            'type' => 'reports_access_request',
            'status' => 'unread',
        ]);

        return true;
    }

    private function notifyReportsAccessRequested(Patient $patient): void
    {
        $fromUserId = SystemActor::userId();

        if ($fromUserId === null) {
            return;
        }

        $patient->loadMissing('user');

        $therapistUserId = (int) $patient->therapist_id;

        $this->notificationService->notify(new ReportsAccessRequested(
            therapistUserId: $therapistUserId,
            fromUserId: $fromUserId,
            patientName: $patient?->fullName() ?? '',
        ));
    }
}
