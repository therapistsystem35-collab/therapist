<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Automation\Support\WhatsAppProvider;
use Carbon\CarbonImmutable;

interface IOutboundMessageRepository
{
    /**
     * Meta accepted the message. A wamid is logged once; a new row takes any webhook event that
     * arrived for it first (whatsapp_orphan_events).
     */
    public function recordAccepted(
        ?string $providerSid,
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        string $providerStatus,
        string $provider = WhatsAppProvider::META,
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void;

    public function recordFailedSend(
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        ?string $errorCode,
        string $provider = WhatsAppProvider::META,
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void;

    /**
     * A message the app held back, merged or never sent on purpose (a limit, a duplicate, a stopped number). Written as a
     * failed row without a provider id, so it shows as "not sent" in the admin WhatsApp page; `$reason` is the error code.
     */
    public function recordNotSent(
        string $templateKey,
        ?int $therapistId,
        string $reason,
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void;

    public function existsForProviderSid(string $providerSid): bool;

    /**
     * Meta webhook status. Moves the message forward only (queued < sent < delivered < read);
     * failed is final and wins over everything before it. Returns the row when the status
     * changed, null when the message is unknown or the update would move it backwards.
     *
     * @param  array{error_message?: ?string, error_details?: ?string, pricing?: ?array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}}  $details
     */
    public function applyStatus(
        string $providerSid,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
        array $details = [],
    ): ?OutboundMessage;

    /**
     * A tap on one of the message's buttons. False when no row has this wamid. The same tap
     * delivered twice (same time and label) counts once.
     */
    public function recordButtonTap(string $providerSid, ?string $text, CarbonImmutable $at): bool;

    /**
     * Applies the stored orphan events of this wamid to its row, oldest first. Returns how many
     * were applied; 0 when there is no row yet.
     */
    public function applyOrphanEvents(string $providerSid): int;

    /**
     * Inserts a row whatsapp:backfill-log rebuilt from another record. Never updates: false when
     * a row with the same backfill_key or provider_sid exists already.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function insertBackfill(array $attributes): bool;
}
