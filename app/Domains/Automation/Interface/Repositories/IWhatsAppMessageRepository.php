<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use App\Domains\Automation\DTO\MessageContext;
use App\Domains\Automation\Models\WhatsAppMessage;
use Carbon\CarbonImmutable;

interface IWhatsAppMessageRepository
{
    public function recordAccepted(
        string $providerMessageId,
        ?string $template,
        string $recipientE164,
        ?MessageContext $context,
    ): void;

    /**
     * Moves the message forward (accepted < sent < delivered < read). Failed is final and wins
     * over everything before it. Returns the row when the status changed, null when the message
     * is unknown or the update would move it backwards.
     */
    public function applyStatus(
        string $providerMessageId,
        string $status,
        CarbonImmutable $at,
        ?string $errorCode = null,
        ?string $errorTitle = null,
    ): ?WhatsAppMessage;
}
