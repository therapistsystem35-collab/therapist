<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\Settings\Interface\Services\IAdminSettingService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use RuntimeException;

final class SendPatientActivationAction
{
    /** @deprecated Use AccountActivationService::RATE_LIMIT_MESSAGE */
    public const string RATE_LIMIT_MESSAGE = AccountActivationService::RATE_LIMIT_MESSAGE;

    public function __construct(
        private readonly IPatientPortalRepository $repository,
        private readonly IAccountActivationService $activationService,
        private readonly PatientPortalActivationService $portalActivationService,
        private readonly IAdminSettingService $adminSettingService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(SendPatientActivationData $data): void
    {
        $this->activationService->validateActivationPhone($data->phone);

        $patient = $this->repository->findWithUser($data->patientId);
        $patientUser = $patient->user;

        if ($patientUser === null) {
            throw new RuntimeException('Patient has no linked user account.');
        }

        if ($this->portalActivationService->hasCompletedActivation($patientUser)) {
            return;
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            return;
        }

        $this->activationService->recordActivationPhone($patientUser, $data->phone);

        $targetUser = $this->activationService->resolveActivationTargetUser($patientUser->fresh());
        $this->activationService->assertActivationSendAllowed($targetUser, $data->actorUserId);
        $this->activationService->markPortalEnabled($patientUser);

        $hadPriorSend = $this->activationService->hadPriorActivationSend($patientUser);

        $responses = PatientPortalAccountCreated::dispatch($patientUser->fresh(), $data->actorUserId);
        $sent = ! in_array(false, $responses, true);

        if ($hadPriorSend && $sent) {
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
