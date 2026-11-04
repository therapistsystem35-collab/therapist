<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Automation\Events\WhatsAppStatusReceived;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppTemplateKey;
use Carbon\CarbonImmutable;

/**
 * Records one delivery status from the Meta webhook. Statuses only move forward. A first
 * "failed" for a message with a context raises WhatsAppMessageFailed. Every status, repeats and
 * late ones included, also raises WhatsAppStatusReceived with Meta's details for the domains that
 * keep their own timeline (the reminder log). Nothing is resent.
 */
final class ProcessWhatsAppStatusAction
{
    public function __construct(private readonly IOutboundMessageRepository $messages) {}

    /**
     * @param  array{error_message?: ?string, error_details?: ?string, pricing?: ?array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}, conversation_origin?: ?string, raw?: array<string, mixed>}  $details
     */
    public function execute(string $providerMessageId, string $status, int $timestamp, ?string $errorCode, ?string $errorTitle, array $details = []): void
    {
        $at = $timestamp > 0
            ? CarbonImmutable::createFromTimestamp($timestamp)->setTimezone((string) config('app.timezone'))
            : CarbonImmutable::now();
        $message = $this->messages->applyStatus($providerMessageId, $status, $at, $errorCode, $errorTitle);

        WhatsAppStatusReceived::dispatch(
            $providerMessageId,
            $status,
            $at,
            $errorCode,
            $errorTitle,
            $details['error_message'] ?? null,
            $details['error_details'] ?? null,
            $details['pricing'] ?? null,
            $details['conversation_origin'] ?? null,
            $details['raw'] ?? [],
        );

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
