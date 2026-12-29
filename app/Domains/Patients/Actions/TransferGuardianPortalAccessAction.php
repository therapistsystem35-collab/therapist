<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\DTO\TransferGuardianPortalAccessData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class TransferGuardianPortalAccessAction
{
    public function __construct(
        private readonly AccountActivationService $activationService,
        private readonly UpdateSharedPatientIdentityAction $updateIdentityAction,
        private readonly RevokeGuardianAccessAction $revokeGuardianAccessAction,
    ) {}

    public function execute(TransferGuardianPortalAccessData $data): void
    {
        $link = GuardianPatient::query()
            ->active()
            ->with(['patient.user'])
            ->findOrFail($data->guardianPatientId);

        $actor = User::query()->findOrFail($data->actorUserId);

        abort_unless(
            $actor->role === UserRole::Patient
            && (int) $link->guardian_user_id === $data->actorUserId,
            Response::HTTP_FORBIDDEN,
        );

        $patient = $link->patient;
        $patientUser = $patient?->user;

        if ($patient === null || $patientUser === null) {
            throw new RuntimeException('Patient has no linked user account.');
        }

        $phone = trim($data->patientPhone);
        $this->activationService->validateActivationPhone($phone);

        $guardianUserId = (int) $link->guardian_user_id;
        $guardianUser = User::query()->findOrFail($guardianUserId);
        $activationWasOnGuardian = trim((string) ($patientUser->phone ?? '')) === '';

        DB::transaction(function () use ($data, $patientUser, $phone): void {
            $currentPhone = trim((string) ($patientUser->phone ?? ''));

            if ($currentPhone !== $phone) {
                $this->updateIdentityAction->execute(
                    (int) $patientUser->id,
                    new UpdateSharedPatientIdentityData(phone: $phone),
                    $data->actorUserId,
                    UserRole::Patient->value,
                );
            }
        });

        if ($activationWasOnGuardian) {
            $this->activationService->invalidatePendingActivationTokens($guardianUser);
        }

        $this->revokeGuardianAccessAction->executeForLink(
            $link->fresh(['patient', 'guardianUser']) ?? $link,
            $data->actorUserId,
            RevokeGuardianAccessAction::REASON_PHONE_TRANSFER,
            AuditAction::PatientGuardianPortalAccessTransferred,
            extraNewValues: [
                'patient_phone' => LogRedactor::maskPhone($phone),
                'guardian_phone' => LogRedactor::maskPhone((string) ($guardianUser->phone ?? '')),
            ],
        );

        $patientUser = $patientUser->fresh() ?? $patientUser;

        if ($this->activationService->hasCompletedActivation($patientUser)) {
            return;
        }

        try {
            $this->activationService->sendPatientActivation(
                (int) $patient->id,
                $phone,
                $data->actorUserId,
            );
        } catch (ActivationRateLimitException) {
            // Phone and guardian link are already committed — portal staff can resend manually.
        }
    }
}
