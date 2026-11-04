<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The Graph API refused a template send (not a throttle: GuardedMessageChannel defers those).
 * Raised by MetaWhatsAppChannel only for a send that carries a correlation id. The message is the
 * redacted copy: the send's parameters are already masked out of it.
 */
final class WhatsAppTemplateRefused
{
    use Dispatchable;

    public function __construct(
        public readonly string $correlationId,
        public readonly string $templateName,
        public readonly ?int $graphCode,
        public readonly ?int $graphSubcode,
        public readonly string $message,
        public readonly ?string $traceId,
        public readonly ?int $httpStatus,
        public readonly CarbonImmutable $refusedAt,
    ) {}
}
