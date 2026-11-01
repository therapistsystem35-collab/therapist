<?php

declare(strict_types=1);

namespace App\Domains\Automation\Enums;

/**
 * What a synchronous caller's send did: went out now, or was held by the budget and put on the
 * whatsapp queue (SendQueuedWhatsAppJob). Both count as success for the caller.
 */
enum WhatsAppSendOutcome
{
    case Sent;
    case Queued;
}
