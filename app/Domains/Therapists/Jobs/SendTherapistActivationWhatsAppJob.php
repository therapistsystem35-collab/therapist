<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\ExceptionHandling\SystemErrorReporter;
use App\Core\Logging\LogRedactor;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\DTO\WhatsAppSendReceipt;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Notifications\Events\System\TherapistActivationMessageFailed;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Queued WhatsApp send for therapist activation (create/resend). Slot reservation
 * happens on the request path before dispatch.
 */
final class SendTherapistActivationWhatsAppJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public readonly int $userId,
        public readonly ?int $actorUserId,
        public readonly bool $hadPriorSend,
    ) {
        $this->onQueue(WhatsAppSendClass::Standard->queue());
    }

    public function handle(
        SendTherapistActivationMessageAction $sendMessageAction,
        AccountActivationService $activationService,
        AuditLogService $auditLogService,
    ): void {
        $user = User::query()->find($this->userId);

        if ($user === null || $user->hasClaimedAccount()) {
            return;
        }

        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return;
        }

        $sentAction = $this->hadPriorSend ? AuditAction::TherapistActivationMessageResent : AuditAction::TherapistActivationMessageSent;
        $receipt = new WhatsAppSendReceipt;
        // Written once a message the send budget held goes out later (SendQueuedWhatsAppJob).
        $sentAudit = new WhatsAppQueuedAudit($sentAction->value, $user->getMorphClass(), (int) $user->id, $this->actorUserId, ['phone_last4' => substr($phone, -4)]);

        try {
            $sent = $sendMessageAction->execute($user, $sentAudit, $receipt);
        } catch (MessageDeliveryException $exception) {
            $activationService->releaseActivationSendSlot($user);
            $this->reportFailure($user, $exception);

            throw $exception;
        }

        if (! $sent) {
            $activationService->releaseActivationSendSlot($user);

            $auditLogService->log(
                AuditAction::TherapistActivationMessageSkippedWhatsappDisabled,
                $user,
                $this->actorUserId,
                [],
                ['phone_last4' => substr($phone, -4)],
            );

            return;
        }

        $auditLogService->log(
            $receipt->wasQueued() ? AuditAction::TherapistActivationMessageQueued : $sentAction,
            $user,
            $this->actorUserId,
            [],
            ['phone_last4' => substr($phone, -4)],
        );
    }

    public function failed(Throwable $exception): void
    {
        $user = User::query()->find($this->userId);

        if ($user !== null) {
            try {
                app(AccountActivationService::class)->releaseActivationSendSlot($user);
            } catch (Throwable) {
                // Best effort.
            }

            $this->reportFailure($user, $exception);
        }
    }

    private function reportFailure(User $user, Throwable $exception): void
    {
        try {
            SystemErrorReporter::report('therapist.activation_message_failed', 'error', [
                'user_id' => (int) $user->id,
                'exception_class' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ], $exception);
        } catch (Throwable) {
            // Logging must never mask delivery failure.
        }

        $fromUserId = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        if ($fromUserId === null) {
            return;
        }

        try {
            $name = trim((string) $user->first_name.' '.(string) $user->last_name);

            app(NotificationService::class)->notify(new TherapistActivationMessageFailed(
                therapistUserId: (int) $user->id,
                fromUserId: (int) $fromUserId,
                therapistName: $name !== '' ? $name : 'Therapist',
                errorMessage: $exception->getMessage(),
            ));
        } catch (Throwable) {
            // Notification must never escape the failure boundary.
        }
    }
}
