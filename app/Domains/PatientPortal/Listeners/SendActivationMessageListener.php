<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Automation\Actions\SendPatientActivationMessageAction;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\Models\Patient;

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
        $patient = Patient::query()
            ->where('user_id', $event->patientUser->id)
            ->latest('id')
            ->first();

        $auditValues = $patient !== null
            ? ['patient_id' => (int) $patient->id, 'actor_user_id' => $event->actorUserId]
            : [];

        // A message the send budget queued logs the sent audit when it goes out.
        $sentAudit = $patient !== null
            ? new WhatsAppQueuedAudit(AuditAction::PatientPortalActivationSent->value, $patient->getMorphClass(), (int) $patient->id, $event->actorUserId, $auditValues)
            : null;

        $receipt = new WhatsAppSendReceipt;
        $sent = $this->messageAction->execute($event->patientUser, $sentAudit, $receipt);

        if ($patient !== null && $sent) {
            $this->auditLogService->log(
                $receipt->wasQueued() ? AuditAction::PatientPortalActivationQueued : AuditAction::PatientPortalActivationSent,
                $patient,
                $event->actorUserId,
                [],
                $auditValues,
            );
        }
    }
}
