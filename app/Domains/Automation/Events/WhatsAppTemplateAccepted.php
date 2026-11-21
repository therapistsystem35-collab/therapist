<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Meta accepted a template send and returned its message id (wamid). Raised by MetaWhatsAppChannel
 * only for a send that carries a correlation id, so its caller can record exactly what went out.
 * The body parameters are the final, sanitized values in the payload. Button parameters (codes in
 * the URL) are never carried.
 */
final class WhatsAppTemplateAccepted
{
    use Dispatchable;

    /**
     * @param  list<string>  $bodyParameters
     */
    public function __construct(
        public readonly string $correlationId,
        public readonly string $wamid,
        public readonly string $templateName,
        public readonly string $language,
        public readonly array $bodyParameters,
        public readonly CarbonImmutable $acceptedAt,
    ) {}
}
