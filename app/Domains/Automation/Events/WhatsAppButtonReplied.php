<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone tapped a quick reply or reply button on one of our messages. contextWamid is the message
 * the tap answers. Text and payload are the button's own label and payload.
 */
final class WhatsAppButtonReplied
{
    use Dispatchable;

    public function __construct(
        public readonly string $contextWamid,
        public readonly string $replyId,
        public readonly ?string $text,
        public readonly ?string $payload,
        public readonly CarbonImmutable $occurredAt,
    ) {}
}
