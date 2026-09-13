<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\Automation\Actions\SendPatientActivationMessageAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\System_Loggings\Services\AuditLogService;

/**
 * Patient portal activation WhatsApp is intentionally never gated by subscription plan features.
 */
final class SendActivationMessageListener
{
    public function __construct(
        private readonly SendPatientActivationMessageAction $messageAction,
        private readonly AccountActivationService $activationService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function handle(PatientPortalAccountCreated $event): void
    {
        $sent = $this->messageAction->execute($event->patientUser);

        $patient = Patient::query()
            ->where('user_id', $event->patientUser->id)
            ->latest('id')
            ->first();

        if ($patient !== null && $sent) {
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
