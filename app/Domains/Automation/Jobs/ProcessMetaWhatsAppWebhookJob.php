<?php

declare(strict_types=1);

namespace App\Domains\Automation\Jobs;

use App\Domains\Automation\Actions\HandleInboundWhatsAppMessageAction;
use App\Domains\Automation\Actions\ProcessWhatsAppStatusAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One Meta webhook delivery: statuses first, then inbound senders. Encrypted because it carries
 * sender phone numbers. Meta retries a delivery it did not get a 200 for, and both steps are
 * safe to repeat (statuses only move forward, the auto-reply is once per sender per 24 hours).
 */
final class ProcessMetaWhatsAppWebhookJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * @param  list<array{id: string, status: string, timestamp: int, error_code: ?string, error_title: ?string}>  $statuses
     * @param  list<array{from: string, id: string, type: string}>  $inbound
     */
    public function __construct(
        public readonly array $statuses,
        public readonly array $inbound,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ProcessWhatsAppStatusAction $statusAction, HandleInboundWhatsAppMessageAction $inboundAction): void
    {
        foreach ($this->statuses as $status) {
            $statusAction->execute(
                $status['id'],
                $status['status'],
                $status['timestamp'],
                $status['error_code'],
                $status['error_title'],
            );
        }

        foreach ($this->inbound as $message) {
            $inboundAction->execute($message['from'], $message['type']);
        }
    }
}
