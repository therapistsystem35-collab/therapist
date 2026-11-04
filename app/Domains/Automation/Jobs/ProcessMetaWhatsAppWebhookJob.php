<?php

declare(strict_types=1);

namespace App\Domains\Automation\Jobs;

use App\Domains\Automation\Actions\HandleInboundWhatsAppMessageAction;
use App\Domains\Automation\Actions\HandleWhatsAppAccountEventAction;
use App\Domains\Automation\Actions\ProcessWhatsAppButtonReplyAction;
use App\Domains\Automation\Actions\ProcessWhatsAppStatusAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One Meta webhook delivery: statuses first, then account events, then inbound senders. Encrypted
 * because it carries sender phone numbers. Meta retries a delivery it did not get a 200 for, and
 * every step is safe to repeat (statuses only move forward, account alerts are deduplicated, the
 * auto-reply is once per sender per 24 hours).
 */
final class ProcessMetaWhatsAppWebhookJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * Not promoted, with a default: a job queued before account events existed has no such
     * property in its payload and still runs.
     *
     * @var list<array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}>
     */
    public array $account = [];

    /**
     * @param  list<array<string, mixed>>  $statuses  MetaWebhookPayload statuses
     * @param  list<array<string, mixed>>  $inbound  MetaWebhookPayload inbound messages
     * @param  list<array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}>  $account
     */
    public function __construct(
        public readonly array $statuses,
        public readonly array $inbound,
        array $account = [],
    ) {
        $this->account = $account;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(
        ProcessWhatsAppStatusAction $statusAction,
        HandleInboundWhatsAppMessageAction $inboundAction,
        HandleWhatsAppAccountEventAction $accountAction,
        ProcessWhatsAppButtonReplyAction $buttonReplyAction,
    ): void {
        // Jobs queued before the reminder log carry only the first five keys; the rest default.
        foreach ($this->statuses as $status) {
            $statusAction->execute(
                $status['id'],
                $status['status'],
                $status['timestamp'],
                $status['error_code'],
                $status['error_title'],
                [
                    'error_message' => $status['error_message'] ?? null,
                    'error_details' => $status['error_details'] ?? null,
                    'pricing' => $status['pricing'] ?? null,
                    'conversation_origin' => $status['conversation_origin'] ?? null,
                    'raw' => $status['raw'] ?? [],
                ],
            );
        }

        foreach ($this->account as $event) {
            $accountAction->execute($event);
        }

        foreach ($this->inbound as $message) {
            $buttonReplyAction->execute(
                $message['id'],
                (int) ($message['timestamp'] ?? 0),
                $message['context_id'] ?? null,
                $message['button_text'] ?? null,
                $message['button_payload'] ?? null,
            );
            $inboundAction->execute($message['from'], $message['type']);
        }
    }
}
