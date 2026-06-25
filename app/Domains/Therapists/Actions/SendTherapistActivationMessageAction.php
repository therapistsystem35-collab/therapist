<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Users\Models\User;
use RuntimeException;

final class SendTherapistActivationMessageAction
{
    public function __construct(
        private readonly IAccountActivationService $activationService,
        private readonly IMessageChannel $messageChannel,
    ) {}

    /**
     * @throws MessageDeliveryException
     * @throws RuntimeException when the therapist has no phone on file
     */
    public function execute(User $user): void
    {
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            throw new RuntimeException('Therapist has no phone number on file.');
        }

        $activationUrl = $this->activationService->issueActivationUrl($user);
        $token = str_contains($activationUrl, '/activate/')
            ? (string) last(explode('/activate/', $activationUrl))
            : $activationUrl;

        $firstName = trim((string) ($user->first_name ?? 'there'));
        $expiryHours = $this->activationService->expiryHours();

        $body = implode("\n", [
            "Hello {$firstName},",
            'Your TheraLink therapist account is ready.',
            "Set your password to activate access: {$activationUrl}",
            "This link expires in {$expiryHours} hours.",
        ]);

        $this->messageChannel->send(new MessageData(
            to: $phone,
            body: $body,
            variables: ['1' => $token],
            contentSid: (string) config('services.twilio.whatsapp_activation_template'),
        ));
    }
}
