<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Events\WhatsAppMessageFailed;
use App\Domains\Automation\Events\WhatsAppStatusReceived;
use App\Domains\Automation\Interface\Repositories\IOutboundMessageRepository;
use App\Domains\Automation\Interface\Repositories\IWhatsAppOrphanEventRepository;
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
    public function __construct(
        private readonly IOutboundMessageRepository $messages,
        private readonly IWhatsAppOrphanEventRepository $orphans,
    ) {}

    /**
     * @param  array{error_message?: ?string, error_details?: ?string, pricing?: ?array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}, conversation_origin?: ?string, raw?: array<string, mixed>}  $details
     */
    public function execute(string $providerMessageId, string $status, int $timestamp, ?string $errorCode, ?string $errorTitle, array $details = []): void
    {
        $at = $timestamp > 0
            ? CarbonImmutable::createFromTimestamp($timestamp)->setTimezone((string) config('app.timezone'))
            : CarbonImmutable::now();
        $message = $this->messages->applyStatus($providerMessageId, $status, $at, $errorCode, $errorTitle, [
            'error_message' => $details['error_message'] ?? null,
            'error_details' => $details['error_details'] ?? null,
            'pricing' => $details['pricing'] ?? null,
        ]);

        if ($message === null && ! $this->messages->existsForProviderSid($providerMessageId)) {
            $this->keepOrphan($providerMessageId, $status, $at, $errorCode, $errorTitle, $details);
        }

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

    /**
     * No row has this wamid yet: the status beat the insert, or the insert failed. Kept so the row
     * takes it when it is inserted. If the row appeared meanwhile, it takes it now.
     *
     * @param  array{error_message?: ?string, error_details?: ?string, pricing?: ?array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}, conversation_origin?: ?string, raw?: array<string, mixed>}  $details
     */
    private function keepOrphan(string $wamid, string $status, CarbonImmutable $at, ?string $errorCode, ?string $errorTitle, array $details): void
    {
        $this->orphans->store($wamid, strtolower($status), $at, hash('sha256', implode('|', [$wamid, strtolower($status), $at->getTimestamp(), $errorCode ?? ''])), [
            'error_code' => $errorCode,
            'error_title' => $errorTitle,
            'error_message' => $details['error_message'] ?? null,
            'error_details' => $details['error_details'] ?? null,
            'pricing_category' => $details['pricing']['category'] ?? null,
            'billable' => $details['pricing']['billable'] ?? null,
            'raw' => $details['raw'] ?? [],
        ]);

        $this->messages->applyOrphanEvents($wamid);
    }
}
