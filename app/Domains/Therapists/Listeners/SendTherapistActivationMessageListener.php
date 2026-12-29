<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Listeners;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Notifications\Events\System\TherapistActivationMessageFailed;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Therapist account activation WhatsApp is intentionally never gated by subscription plan features.
 */
final class SendTherapistActivationMessageListener implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        private readonly SendTherapistActivationMessageAction $sendMessageAction,
        private readonly AuditLogService $auditLogService,
        private readonly NotificationService $notificationService,
    ) {}

    /** Runs on the whatsapp queue. A message the send budget holds goes back on it as SendQueuedWhatsAppJob. */
    public function viaQueue(): string
    {
        return WhatsAppSendClass::Standard->queue();
    }

    public function handle(TherapistAccountCreated $event): void
    {
        $user = $event->user->fresh();

        if ($user === null) {
            return;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '' || $user->hasClaimedAccount()) {
            return;
        }

        $receipt = new WhatsAppSendReceipt;
        $sentAudit = new WhatsAppQueuedAudit(AuditAction::TherapistActivationMessageSent->value, $user->getMorphClass(), (int) $user->id, null, ['phone_last4' => substr($phone, -4)]);

        try {
            $sent = $this->sendMessageAction->execute($user, $sentAudit, $receipt);
        } catch (\Throwable $exception) {
            $this->logActivationFailure($user, $exception);
            $this->notifyAdminOfFailure($user, $exception);

            return;
        }

        if (! $sent) {
            $this->auditLogService->log(
                AuditAction::TherapistActivationMessageSkippedWhatsappDisabled,
                $user,
                null,
                [],
                ['phone_last4' => substr($phone, -4)],
            );

            session()->flash('therapist_activation_whatsapp_failed', true);

            return;
        }

        $this->auditLogService->log(
            $receipt->wasQueued() ? AuditAction::TherapistActivationMessageQueued : AuditAction::TherapistActivationMessageSent,
            $user,
            null,
            [],
            ['phone_last4' => substr($phone, -4)],
        );
    }

    private function logActivationFailure(User $user, \Throwable $exception): void
    {
        try {
            SystemErrorReporter::report('therapist.activation_message_failed', 'error', [
                'user_id' => (int) $user->id,
                'error' => $exception->getMessage(),
            ], $exception);
        } catch (\Throwable) {
            // Logging must never mask the original delivery failure.
        }
    }

    private function notifyAdminOfFailure(User $user, \Throwable $exception): void
    {
        $fromUserId = $this->systemUserId();

        if ($fromUserId === null) {
            return;
        }

        $therapistName = trim((string) $user->first_name.' '.(string) $user->last_name);

        $this->notificationService->notify(new TherapistActivationMessageFailed(
            therapistUserId: (int) $user->id,
            fromUserId: $fromUserId,
            therapistName: $therapistName !== '' ? $therapistName : 'Therapist',
            errorMessage: $exception->getMessage(),
        ));
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
