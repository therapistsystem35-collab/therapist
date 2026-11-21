<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use App\Domains\Automation\DTO\WhatsAppFailedSend;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A domain dropped a WhatsApp send before it reached Meta (a deferred reminder whose appointment
 * started). Automation writes the failed outbound_messages row, so the message log shows it.
 */
final class WhatsAppSendDropped
{
    use Dispatchable;

    public function __construct(public readonly WhatsAppFailedSend $send) {}
}
