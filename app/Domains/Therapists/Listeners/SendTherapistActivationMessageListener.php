<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Listeners;

use App\Domains\Notifications\Events\System\TherapistActivationMessageFailed;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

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
        private readonly IAuditLogService $auditLogService,
        private readonly INotificationService $notificationService,
    ) {}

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

        try {
            $sent = $this->sendMessageAction->execute($user);
        } catch (\Throwable $exception) {
            $this->logActivationFailure($user, $exception);
            $this->notifyAdminOfFailure($user, $exception);

            return;
        }

        if (! $sent) {
            $this->auditLogService->log(
                'therapist.activation_message_skipped_whatsapp_disabled',
                $user,
                null,
                [],
                ['phone_last4' => substr($phone, -4)],
            );

            session()->flash('therapist_activation_whatsapp_failed', true);

            return;
        }

        $this->auditLogService->log(
            'therapist.activation_message_sent',
            $user,
            null,
            [],
            ['phone_last4' => substr($phone, -4)],
        );
    }

    private function logActivationFailure(User $user, \Throwable $exception): void
    {
        try {
            Log::channel('logbull')->error('therapist.activation_message_failed', [
                'user_id' => (int) $user->id,
                'error' => $exception->getMessage(),
            ]);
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
