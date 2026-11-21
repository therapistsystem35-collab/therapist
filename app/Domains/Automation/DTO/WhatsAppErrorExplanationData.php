<?php

declare(strict_types=1);

namespace App\Domains\Automation\DTO;

/**
 * A WhatsApp error in plain language: a short label for lists and filters, what happened, and
 * what to do about it. `reason` groups codes that mean the same thing, for the error filter.
 */
final readonly class WhatsAppErrorExplanationData
{
    public function __construct(
        public string $reason,
        public string $label,
        public string $explanation,
        public string $whatToDo,
    ) {}
}
