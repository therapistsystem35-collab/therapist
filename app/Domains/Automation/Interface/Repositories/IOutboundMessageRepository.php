<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonImmutable;

interface IOutboundMessageRepository
{
    public function recordAccepted(
        ?string $providerSid,
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        string $providerStatus,
        string $provider = 'twilio',
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void;

    public function recordFailedSend(
        string $templateKey,
        ?int $therapistId,
        ?int $userId,
        ?string $errorCode,
        string $provider = 'twilio',
        ?MessageContext $context = null,
        ?string $recipientHash = null,
    ): void;

    /** Applies a provider receipt. Returns false when the SID is unknown. */
    public function applyReceipt(string $providerSid, string $providerStatus, ?string $errorCode): bool;

    /**
     * Meta webhook status. Moves the message forward only (queued < sent < delivered < read);
     * failed is final and wins over everything before it. Returns the row when the status
     * changed, null when the message is unknown or the update would move it backwards.
     */
    public function applyStatus(
        string $providerSid,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
    ): ?OutboundMessage;
}
