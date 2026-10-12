<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

interface IOutboundMessageRepository
{
    public function recordAccepted(?string $providerSid, string $templateKey, ?int $therapistId, ?int $userId, string $providerStatus): void;

    public function recordFailedSend(string $templateKey, ?int $therapistId, ?int $userId, ?string $errorCode): void;

    /** Applies a provider receipt. Returns false when the SID is unknown. */
    public function applyReceipt(string $providerSid, string $providerStatus, ?string $errorCode): bool;
}
