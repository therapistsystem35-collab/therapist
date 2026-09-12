<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\PatientPortal\DTO\PatientPortalActivationContextData;
use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Interface\Services\IUserAccountStatusService;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;

final class PatientPortalActivationService
{
    public function __construct(
        private readonly IAccountActivationService $activationService,
        private readonly IUserAccountStatusService $userAccountStatus,
    ) {}

    public function buildContext(Patient $patient): PatientPortalActivationContextData
    {
        $patientUser = $patient->user;
        $displayName = $patientUser !== null
            ? trim(collect([$patientUser->first_name, $patientUser->last_name])->filter()->implode(' '))
            : 'Patient';

        if ($patientUser === null || $this->hasCompletedActivation($patientUser)) {
            return new PatientPortalActivationContextData(
                showSection: false,
                patientDisplayName: $displayName !== '' ? $displayName : 'Patient',
                phone: '',
                recipientLabel: 'Patient',
                usesGuardianPhone: false,
                lastSentAtIso: null,
            );
        }

        $activationTarget = $this->activationService->resolveActivationTargetUser($patientUser);

        if ($this->userAccountStatus->wasProvisionedWithAdminPassword($activationTarget)) {
            return new PatientPortalActivationContextData(
                showSection: false,
                patientDisplayName: $displayName !== '' ? $displayName : 'Patient',
                phone: trim((string) ($activationTarget->phone ?? '')),
                recipientLabel: 'Patient',
                usesGuardianPhone: false,
                lastSentAtIso: null,
            );
        }

        if (! $this->patientHasGuardian($patient)) {
            $phone = trim((string) ($patientUser->phone ?? ''));
            $lastSent = $this->activationService->lastActivationSentAt($patientUser);

            return new PatientPortalActivationContextData(
                showSection: true,
                patientDisplayName: $displayName !== '' ? $displayName : 'Patient',
                phone: $phone,
                recipientLabel: 'Patient',
                usesGuardianPhone: false,
                lastSentAtIso: $lastSent?->toIso8601String(),
                hasPriorSend: $this->userAccountStatus->hasPendingActivationToken($patientUser) || $lastSent !== null,
            );
        }

        $phoneUser = $this->activationService->resolveActivationPhoneUser($patientUser);
        $usesGuardianPhone = $phoneUser !== null && (int) $phoneUser->id !== (int) $patientUser->id;
        $phone = trim((string) ($phoneUser?->phone ?? ''));
        $lastSent = $this->activationService->lastActivationSentAt($patientUser);
        $guardianLink = GuardianPatient::query()
            ->active()
            ->where('patient_id', $patient->id)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->first();
        $guardianUser = $guardianLink?->guardianUser;
        $guardianName = $guardianUser !== null
            ? trim(UserNamePresenter::format($guardianUser))
            : '';

        return new PatientPortalActivationContextData(
            showSection: true,
            patientDisplayName: $displayName !== '' ? $displayName : 'Patient',
            phone: $phone,
            recipientLabel: $usesGuardianPhone ? 'Guardian' : 'Patient',
            usesGuardianPhone: $usesGuardianPhone,
            lastSentAtIso: $lastSent?->toIso8601String(),
            hasPriorSend: $this->userAccountStatus->hasPendingActivationToken($activationTarget) || $lastSent !== null,
            guardianName: $guardianName !== '' ? $guardianName : null,
            guardianRelationship: $guardianLink?->relationship,
            guardianPhone: $guardianUser?->phone,
        );
    }

    public function hasCompletedActivation(User $patientUser): bool
    {
        return $this->activationService->hasCompletedActivation($patientUser);
    }

    /**
     * Portal badge for the clinical patient user — not the guardian activation proxy.
     */
    public function resolvePortalAccessBadge(User $patientUser): PortalAccessBadge
    {
        if ($patientUser->hasClaimedAccount()) {
            return PortalAccessBadge::Active;
        }

        if ($this->userAccountStatus->wasProvisionedWithAdminPassword($patientUser)) {
            return PortalAccessBadge::AwaitingFirstLogin;
        }

        if (AccountActivationToken::query()
            ->where('user_id', $patientUser->id)
            ->whereNotNull('consumed_at')
            ->exists()) {
            return PortalAccessBadge::AwaitingFirstLogin;
        }

        $lastSent = $this->activationService->lastActivationSentAt($patientUser);

        if ($this->userAccountStatus->hasPendingActivationToken($patientUser) || $lastSent !== null) {
            return PortalAccessBadge::ActivationPending;
        }

        return PortalAccessBadge::NotActivated;
    }

    public function activationTargetHasClaimedAccount(User $patientUser): bool
    {
        return $this->activationService
            ->resolveActivationTargetUser($patientUser)
            ->hasClaimedAccount();
    }

    private function patientHasGuardian(Patient $patient): bool
    {
        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $patient->id)
            ->exists();
    }
}
