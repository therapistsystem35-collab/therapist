<?php

declare(strict_types=1);

namespace App\Domains\Automation\Interface\Channels;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\Enums\WhatsAppSendOutcome;
use App\Domains\Automation\Exceptions\MessageDeliveryException;

/**
 * For a caller that sends inside a request (an admin creating an account): send now when the
 * budget allows, otherwise put the message on the whatsapp queue instead of failing or waiting.
 */
interface IQueueableMessageChannel
{
    /**
     * @param  WhatsAppQueuedAudit|null  $sentAudit  written by the queued job once the message goes out
     *
     * @throws MessageDeliveryException when the provider refuses a message sent now
     */
    public function sendOrQueue(MessageData $data, ?WhatsAppQueuedAudit $sentAudit = null): WhatsAppSendOutcome;
}
