<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * One delivery status from the Meta webhook, as Meta sent it, whether or not it moved the outbound
 * log forward. Raised for every status (repeats included); listeners dedupe. occurredAt is Meta's
 * own timestamp. The raw object has no recipient number.
 */
final class WhatsAppStatusReceived
{
    use Dispatchable;

    /**
     * @param  array{billable: ?bool, pricing_model: ?string, category: ?string, type: ?string}|null  $pricing
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $wamid,
        public readonly string $status,
        public readonly CarbonImmutable $occurredAt,
        public readonly ?string $errorCode = null,
        public readonly ?string $errorTitle = null,
        public readonly ?string $errorMessage = null,
        public readonly ?string $errorDetails = null,
        public readonly ?array $pricing = null,
        public readonly ?string $conversationOrigin = null,
        public readonly array $raw = [],
    ) {}
}
