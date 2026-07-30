<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Carbon;

final class ResendDuePatientActivationLinksAction
{
    public const int RESEND_INTERVAL_HOURS = 1;

    public function __construct(
        private readonly IAccountActivationService $activationService,
        private readonly PatientPortalActivationService $portalActivationService,
        private readonly SendPatientActivationAction $sendActivationAction,
    ) {}

    public function execute(): int
    {
        $sent = 0;
        $dueBefore = now()->subHours(self::RESEND_INTERVAL_HOURS);

        Patient::query()
            ->whereHas('user', static fn ($query) => $query->whereNotNull('portal_enabled_at'))
            ->with(['user'])
            ->chunkById(100, function ($patients) use (&$sent, $dueBefore): void {
                foreach ($patients as $patient) {
                    if ($this->resendIfDue($patient, $dueBefore)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function resendIfDue(Patient $patient, Carbon $dueBefore): bool
    {
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return false;
        }

        if ($this->portalActivationService->hasCompletedActivation($patientUser)) {
            return false;
        }

        $targetUser = $this->activationService->resolveActivationTargetUser($patientUser);

        if ($targetUser->wasProvisionedWithAdminPassword()) {
            return false;
        }

        if (! $targetUser->canReceiveActivationResend()) {
            return false;
        }

        $phoneUser = $this->activationService->resolveActivationPhoneUser($patientUser);
        $phone = trim((string) ($phoneUser?->phone ?? ''));

        if ($phone === '') {
            return false;
        }

        $lastSent = $this->activationService->lastActivationSentAt($patientUser);

        if ($lastSent !== null && $lastSent->isAfter($dueBefore)) {
            return false;
        }

        try {
            $this->sendActivationAction->execute(new SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: $phone,
                actorUserId: (int) $patient->therapist_id,
            ));
        } catch (ActivationRateLimitException) {
            return false;
        }

        return true;
    }
}
