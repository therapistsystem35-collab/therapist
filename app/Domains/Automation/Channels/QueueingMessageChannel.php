<?php

declare(strict_types=1);

namespace App\Domains\Automation\Channels;

use App\Domains\Automation\DTO\MessageData;
use App\Domains\Automation\DTO\WhatsAppQueuedAudit;
use App\Domains\Automation\Enums\WhatsAppSendOutcome;
use App\Domains\Automation\Exceptions\WhatsAppSendDeferred;
use App\Domains\Automation\Interface\Channels\IMessageChannel;
use App\Domains\Automation\Interface\Channels\IQueueableMessageChannel;
use App\Domains\Automation\Jobs\SendQueuedWhatsAppJob;
use App\Domains\Automation\Support\WhatsAppBackoff;

/**
 * Sends through the bound (guarded) channel. When the budget or a Meta throttle holds the message,
 * it goes on the whatsapp queue as an encrypted SendQueuedWhatsAppJob, delayed by the same backoff
 * a queued send would use, and the caller is told it was queued.
 */
final class QueueingMessageChannel implements IQueueableMessageChannel
{
    public function __construct(private readonly IMessageChannel $channel) {}

    public function sendOrQueue(MessageData $data, ?WhatsAppQueuedAudit $sentAudit = null): WhatsAppSendOutcome
    {
        try {
            $this->channel->send($data);
        } catch (WhatsAppSendDeferred $deferred) {
            $throttleRetries = $deferred->reason->isMetaThrottle() ? 1 : 0;

            $job = new SendQueuedWhatsAppJob($data, $sentAudit);
            $job->deferrals = 1;
            $job->throttleRetries = $throttleRetries;
            $job->deferredSince = now()->getTimestamp();
            $job->delay(now()->addSeconds(WhatsAppBackoff::delay($deferred, $throttleRetries)));

            dispatch($job);

            return WhatsAppSendOutcome::Queued;
        }

        return WhatsAppSendOutcome::Sent;
    }
}
