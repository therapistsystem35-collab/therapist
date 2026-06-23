<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Listeners;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Events\TherapistAccountCreated;
use Illuminate\Contracts\Queue\ShouldQueue;

final class SendTherapistActivationMessageListener implements ShouldQueue
{
    public function __construct(
        private readonly IAccountActivationService $activationService,
        private readonly IMessageChannel $messageChannel,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(TherapistAccountCreated $event): void
    {
        $user = $event->user;
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            return;
        }

        $url = $this->activationService->issueActivationUrl($user);
        $firstName = trim((string) ($user->first_name ?? 'there'));
        $expiryHours = $this->activationService->expiryHours();

        $body = implode("\n", [
            "Hello {$firstName},",
            'Your TheraLink therapist account is ready.',
            "Set your password to activate access: {$url}",
            "This link expires in {$expiryHours} hours.",
        ]);

        $this->messageChannel->send(new MessageData(
            to: $phone,
            body: $body,
        ));

        $this->auditLogService->log(
            'therapist.activation_message_sent',
            $user,
            null,
            [],
            ['phone_last4' => substr($phone, -4)],
        );
    }
}
