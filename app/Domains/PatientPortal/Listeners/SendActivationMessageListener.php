<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\Automation\Actions\SendPatientActivationMessageAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

/**
 * Patient portal activation WhatsApp is intentionally never gated by subscription plan features.
 */
final class SendActivationMessageListener
{
    public function __construct(
        private readonly SendPatientActivationMessageAction $messageAction,
        private readonly IAccountActivationService $activationService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(PatientPortalAccountCreated $event): void
    {
        $activationUrl = $this->activationService->issueActivationUrl($event->patientUser);

        $this->messageAction->execute($event->patientUser, $activationUrl);

        $patient = Patient::query()
            ->where('user_id', $event->patientUser->id)
            ->latest('id')
            ->first();

        if ($patient !== null) {
            $this->auditLogService->log(
                'patient.portal_activation_sent',
                $patient,
                $event->actorUserId,
                [],
                ['patient_id' => (int) $patient->id, 'actor_user_id' => $event->actorUserId],
            );
        }
    }
}
