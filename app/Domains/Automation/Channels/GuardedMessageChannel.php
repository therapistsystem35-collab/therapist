<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppFailedSend;
use App\Domains\Automation\Enums\WhatsAppDeferralReason;
use App\Domains\Automation\Enums\WhatsAppSendClass;
use App\Domains\Automation\Exceptions\MessageDeliveryException;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Services\WhatsAppSendBudget;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Automation\Support\WhatsAppRecipientHash;
use App\Domains\Automation\Support\WhatsAppTemplateKey;

/**
 * Every outbound WhatsApp message passes here, whichever provider is bound. The send budget is
 * asked first; over budget, nothing is sent and WhatsAppSendDeferred is thrown. A Meta throttle
 * code from the provider becomes WhatsAppSendDeferred too, and a throughput throttle starts a
 * cooldown for standard sends. Any other failure passes through unchanged.
 */
final class GuardedMessageChannel implements IMessageChannel
{
    public function __construct(
        private readonly IMessageChannel $inner,
        private readonly WhatsAppSendBudget $budget,
        private readonly WhatsAppRecipientHash $recipientHash,
    ) {}

    public function inner(): IMessageChannel
    {
        return $this->inner;
    }

    public function send(MessageData $data): void
    {
        $hash = $this->recipientHash->of($data->to);
        $decision = $this->budget->acquire(WhatsAppSendClass::for($data), $hash);

        if (! $decision->allowed && $decision->reason !== null) {
            throw new WhatsAppSendDeferred($decision->reason, $decision->retryAfterSeconds);
        }

        try {
            $this->inner->send($data);
        } catch (MessageDeliveryException $e) {
            $reason = $e->metaError()?->throttleReason();

            if ($reason === null) {
                throw $e;
            }

            if ($reason === WhatsAppDeferralReason::MetaThroughput) {
                $this->budget->coolDown((int) config('whatsapp.meta_throttle_cooldown_seconds'));
            }

            throw new WhatsAppSendDeferred($reason, 0, $this->failedSend($data, $e, $hash), $e);
        }
    }

    private function failedSend(MessageData $data, MessageDeliveryException $e, ?string $hash): WhatsAppFailedSend
    {
        $graphCode = $e->metaError()?->graphCode;

        return new WhatsAppFailedSend(
            templateKey: $data->templateKey
                ?? ($data->template !== null ? WhatsAppTemplateKey::fromMetaTemplate($data->template->template) : WhatsAppTemplateKey::fromContentSid($data->contentSid)),
            therapistId: $data->therapistId,
            userId: $data->userId,
            errorCode: $graphCode !== null ? (string) $graphCode : null,
            provider: WhatsAppProvider::META,
            context: $data->context,
            recipientHash: $hash,
        );
    }
}
