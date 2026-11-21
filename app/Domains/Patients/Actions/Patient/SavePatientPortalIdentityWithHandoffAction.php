<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffResult;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientIdentityService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Persist portal identity (and optional overview profile attrs) with guardian
 * phone-handoff confirmation + activation side effects.
 *
 * Caller (Filament Concern) owns authorize, Livewire validation, locked-field
 * gates, and UI (modal open / notifications / ValidationException remapping).
 *
 * Profile attrs and identity are written in one transaction; activation is sent after commit.
 *
 * Behaviour freeze: when handoff is required and `$skipHandoffConfirm` is false,
 * this Action returns without writing identity, profile attrs, or activation.
 */
class SavePatientPortalIdentityWithHandoffAction
{
    public function __construct(
        private readonly PatientIdentityService $patientIdentityService,
        private readonly UpdateSharedPatientIdentityAction $updateSharedPatientIdentityAction,
        private readonly UpdatePatientProfileDetailsAction $updatePatientProfileDetailsAction,
        private readonly AccountActivationService $activationService,
    ) {}

    public function execute(SavePatientPortalIdentityWithHandoffData $data): SavePatientPortalIdentityWithHandoffResult
    {
        $patient = Patient::query()->with('user')->find($data->patientId);

        if ($patient === null) {
            throw (new ModelNotFoundException)->setModel(Patient::class, [$data->patientId]);
        }

        $user = $patient->user;

        if ($user === null || (int) $user->id !== $data->userId) {
            throw (new ModelNotFoundException)->setModel(User::class, [$data->userId]);
        }

        $identity = $data->identity;

        if (
            $identity !== null
            && ! $data->skipHandoffConfirm
            && $this->requiresHandoffConfirmation($user, $identity)
        ) {
            return SavePatientPortalIdentityWithHandoffResult::needsHandoffConfirmation();
        }

        // Profile attrs + identity commit together: a 403 or 422 from the identity write saves nothing.
        DB::transaction(function () use ($data, $patient, $identity): void {
            if (
                $data->mode === PortalIdentitySaveMode::Overview
                && $data->overviewProfileAttributes !== null
            ) {
                $this->updatePatientProfileDetailsAction->executeAttributes(
                    $patient,
                    $data->overviewProfileAttributes,
                );
            }

            if ($identity !== null) {
                $this->updateSharedPatientIdentityAction->execute(
                    $data->userId,
                    $identity,
                    $data->actorUserId,
                    $data->actorRole,
                );
            }
        });

        $activationRateLimitMessage = $identity !== null
            ? $this->maybeDispatchHandoffActivation(
                $patient,
                $user->fresh() ?? $user,
                $identity,
                $data->actorUserId,
            )
            : null;

        return SavePatientPortalIdentityWithHandoffResult::saved($activationRateLimitMessage);
    }

    private function requiresHandoffConfirmation(User $user, UpdateSharedPatientIdentityData $identity): bool
    {
        if ($identity->phone === null) {
            return false;
        }

        return $this->patientIdentityService
            ->requiresGuardianHandoffConfirmation($user, trim($identity->phone));
    }

    private function maybeDispatchHandoffActivation(
        Patient $patient,
        User $user,
        UpdateSharedPatientIdentityData $identity,
        int $actorUserId,
    ): ?string {
        if ($identity->phone === null || trim($identity->phone) === '') {
            return null;
        }

        if (! $this->patientIdentityService->shouldSendHandoffActivation($user)) {
            return null;
        }

        try {
            $this->activationService->sendPatientActivation(
                (int) $patient->id,
                trim($identity->phone),
                $actorUserId,
            );
        } catch (ActivationRateLimitException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}
