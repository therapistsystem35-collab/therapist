<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

final class SendPatientActivationAction
{
    private const int MAX_SENDS_PER_HOUR = 3;

    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAccountActivationService $activationService,
        private readonly PatientPortalActivationService $portalActivationService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(SendPatientActivationData $data): void
    {
        Validator::make(
            ['phone' => $data->phone],
            ['phone' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/']],
            ['phone.regex' => 'Phone must start with + followed by digits (e.g. +9613000001).'],
        )->validate();

        $patient = $this->repository->findWithUser($data->patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            throw new RuntimeException('Patient has no linked user account.');
        }

        if ($this->portalActivationService->hasCompletedActivation($patientUser)) {
            return;
        }

        $phone = trim($data->phone);
        $phoneUser = $this->activationService->resolveSmsPhoneUser($patientUser);

        if ($phoneUser === null) {
            $patientUser->forceFill(['phone' => $phone])->save();
            $phoneUser = $this->activationService->resolveSmsPhoneUser($patientUser->fresh());
        }

        if ($phoneUser === null) {
            throw new RuntimeException('No phone destination available. Add a patient or guardian phone number first.');
        }

        $phoneUser->forceFill(['phone' => $phone])->save();

        $rateLimitKey = 'portal-activation:'.$patientUser->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_SENDS_PER_HOUR)) {
            throw new ActivationRateLimitException(
                'Too many activation messages sent. Try again in an hour.'
            );
        }

        RateLimiter::hit($rateLimitKey, 3600);

        if ($patientUser->portal_enabled_at === null) {
            $patientUser->forceFill(['portal_enabled_at' => now()])->save();
        }

        $hadPriorSend = AccountActivationToken::query()
            ->where('user_id', $this->activationService->resolveActivationTargetUser($patientUser)->id)
            ->exists();

        PatientPortalAccountCreated::dispatch($patientUser->fresh());

        if ($hadPriorSend) {
            $this->auditLogService->log(
                'patient.portal_activation_resent',
                $patient,
                $data->actorUserId,
                [],
                ['patient_id' => $data->patientId, 'actor_user_id' => $data->actorUserId],
            );
        }
    }
}
