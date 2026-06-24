<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Listeners;

use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Actions\SendTherapistActivationMessageAction;
use App\Domains\Therapists\Events\TherapistAccountCreated;

final class SendTherapistActivationMessageListener
{
    public function __construct(
        private readonly SendTherapistActivationMessageAction $sendMessageAction,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(TherapistAccountCreated $event): void
    {
        $user = $event->user;
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '' || $user->hasClaimedAccount()) {
            return;
        }

        try {
            $this->sendMessageAction->execute($user);
        } catch (MessageDeliveryException) {
            // Swallow — delivery failure must never retry or block therapist creation.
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
}
