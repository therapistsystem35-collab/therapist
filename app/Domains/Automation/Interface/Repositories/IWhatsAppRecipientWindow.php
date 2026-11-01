<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Repositories;

use Carbon\CarbonImmutable;

/**
 * Unique numbers messaged in the last 24 hours, read from outbound_messages.recipient_hash. Failed
 * sends and auto-replies (no hash) are not counted: neither uses up Meta's messaging limit.
 */
interface IWhatsAppRecipientWindow
{
    public function count(): int;

    public function contains(string $recipientHash): bool;

    /** When the oldest counted send in the window happened, or null when the window is empty. */
    public function oldestAt(): ?CarbonImmutable;
}
