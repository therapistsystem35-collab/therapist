<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use Carbon\CarbonImmutable;

/**
 * Records one delivery status from the Meta webhook. Statuses only move forward. A first
 * "failed" for a message with a context raises WhatsAppMessageFailed. Nothing is resent.
 */
final class ProcessWhatsAppStatusAction
{
    public function __construct(private readonly IOutboundMessageRepository $messages) {}

    public function execute(string $providerMessageId, string $status, int $timestamp, ?string $errorCode, ?string $errorTitle): void
    {
        $at = $timestamp > 0
            ? CarbonImmutable::createFromTimestamp($timestamp)->setTimezone((string) config('app.timezone'))
            : CarbonImmutable::now();
        $message = $this->messages->applyStatus($providerMessageId, $status, $at, $errorCode, $errorTitle);

        if ($message === null
            || $message->status !== OutboundMessage::STATUS_FAILED
            || $message->context_type === null
            || $message->context_id === null) {
            return;
        }

        // Listeners match on the Meta template name, as the message was sent.
        $templateKey = (string) $message->template_key;

        WhatsAppMessageFailed::dispatch(
            (string) $message->context_type,
            (int) $message->context_id,
            WhatsAppTemplateKey::metaNameFor($templateKey) ?? $templateKey,
            $errorCode,
            $errorTitle,
        );
    }
}
