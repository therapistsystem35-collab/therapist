<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\Actions\SendPatientActivationAction;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\Patients\Actions\UpdateSharedPatientIdentityAction;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffData;
use App\Domains\Patients\DTO\Patient\SavePatientPortalIdentityWithHandoffResult;
use App\Domains\Patients\DTO\Patient\UpdateSharedPatientIdentityData;
use App\Domains\Patients\Enums\PortalIdentitySaveMode;
use App\Domains\Patients\Interface\Services\IPatientIdentityService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Persist portal identity (and optional overview profile attrs) with guardian
 * phone-handoff confirmation + activation side effects.
 *
 * Caller (Filament Concern) owns authorize, Livewire validation, locked-field
 * gates, and UI (modal open / notifications / ValidationException remapping).
 *
 * Behaviour freeze: when handoff is required and `$skipHandoffConfirm` is false,
 * this Action returns without writing identity, profile attrs, or activation.
 */
class SavePatientPortalIdentityWithHandoffAction
{
    public function __construct(
        private readonly IPatientIdentityService $patientIdentityService,
        private readonly UpdateSharedPatientIdentityAction $updateSharedPatientIdentityAction,
        private readonly UpdatePatientProfileDetailsAction $updatePatientProfileDetailsAction,
        private readonly SendPatientActivationAction $sendPatientActivationAction,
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

        if (
            $data->mode === PortalIdentitySaveMode::Overview
            && $data->overviewProfileAttributes !== null
        ) {
            $this->updatePatientProfileDetailsAction->executeAttributes(
                $patient,
                $data->overviewProfileAttributes,
            );
        }

        $activationRateLimitMessage = null;

        if ($identity !== null) {
            $this->updateSharedPatientIdentityAction->execute(
                $data->userId,
                $identity,
                $data->actorUserId,
                $data->actorRole,
            );

            $activationRateLimitMessage = $this->maybeDispatchHandoffActivation(
                $patient,
                $user->fresh() ?? $user,
                $identity,
                $data->actorUserId,
            );
        }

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
            $this->sendPatientActivationAction->execute(new SendPatientActivationData(
                patientId: (int) $patient->id,
                phone: trim($identity->phone),
                actorUserId: $actorUserId,
            ));
        } catch (ActivationRateLimitException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}
