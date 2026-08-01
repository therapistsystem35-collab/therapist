<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

use App\Domains\AiAssistant\Enums\CopilotCapability;

final readonly class CapabilityRouteResult
{
    public function __construct(
        public CopilotCapability $capability,
        public float $confidence,
    ) {}
}
