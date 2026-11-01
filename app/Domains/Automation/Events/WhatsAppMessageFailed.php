<?php

declare(strict_types=1);

namespace App\Domains\Automation\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Meta reported a message as failed after accepting it. Domains listen for their own context
 * type (appointments audit a failed reminder).
 */
final class WhatsAppMessageFailed
{
    use Dispatchable;

    public function __construct(
        public readonly string $contextType,
        public readonly int $contextId,
        public readonly ?string $template,
        public readonly ?string $errorCode,
        public readonly ?string $errorTitle,
    ) {}
}
