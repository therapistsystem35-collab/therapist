<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Support\ActivationWhatsAppVariables;
use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Settings\Services\AdminSettingService;
use App\Domains\Users\Models\User;
use RuntimeException;

final class SendTherapistActivationMessageAction
{
    public function __construct(
        private readonly AccountActivationService $activationService,
        private readonly IMessageChannel $messageChannel,
        private readonly AdminSettingService $adminSettingService,
    ) {}

    /**
     * @throws MessageDeliveryException
     * @throws RuntimeException when the therapist has no phone on file
     */
    public function execute(User $user): bool
    {
        $phone = trim((string) ($user->phone ?? ''));

        if ($phone === '') {
            throw new RuntimeException('Therapist has no phone number on file.');
        }

        if (! $this->adminSettingService->areWhatsAppRemindersEnabled()) {
            return false;
        }

        $activationLink = $this->activationService->issueActivationLinkData($user);
        $activationUrl = $activationLink->url;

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
            variables: ActivationWhatsAppVariables::fromToken($activationLink->token),
            contentSid: ActivationWhatsAppVariables::activationTemplateSid(),
            therapistId: (int) $user->id,
            userId: (int) $user->id,
            template: ActivationWhatsAppVariables::metaMessage($activationLink->token),
            context: new MessageContext(MessageContext::USER, (int) $user->id),
        ));

        return true;
    }
}
