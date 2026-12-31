<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Automation\Actions\SendPatientActivationMessageAction;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\Patients\Models\Patient;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Patient portal activation WhatsApp is intentionally never gated by subscription plan features.
 *
 * Queued on the standard WhatsApp queue so the Meta API call never runs inside the
 * staff member's request; the send slot was already reserved on the request path.
 * One try only: a retry could deliver a second activation link.
 */
final class SendActivationMessageListener implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        private readonly SendPatientActivationMessageAction $messageAction,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function viaQueue(): string
    {
        return (string) config('whatsapp.queues.standard');
    }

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

        if ($sent && $event->hadPriorSend) {
            $this->logResent($event);
        }
    }

    /**
     * Only a send that went out (or that the send budget queued) counts as a resend.
     */
    private function logResent(PatientPortalAccountCreated $event): void
    {
        $patient = $event->patientId !== null ? Patient::query()->find($event->patientId) : null;

        if ($patient === null) {
            return;
        }

        $this->auditLogService->log(
            AuditAction::PatientPortalActivationResent,
            $patient,
            $event->actorUserId,
            [],
            ['patient_id' => (int) $patient->id, 'actor_user_id' => $event->actorUserId],
        );
    }
}
