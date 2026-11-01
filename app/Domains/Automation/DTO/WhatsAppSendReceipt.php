<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

use App\Domains\Automation\Enums\WhatsAppSendOutcome;

/**
 * Filled in by a sender that returns only true or false, so the caller can tell a message sent now
 * from one the budget put on the queue (both return true) and audit `*_queued` for the second.
 */
final class WhatsAppSendReceipt
{
    public WhatsAppSendOutcome $outcome = WhatsAppSendOutcome::Sent;

    public function wasQueued(): bool
    {
        return $this->outcome === WhatsAppSendOutcome::Queued;
    }
}
