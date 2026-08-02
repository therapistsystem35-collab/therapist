<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolDomainRouteSource;

final readonly class ToolDomainRouteResult
{
    public function __construct(
        public ToolDomain $domain,
        public float $confidence,
        public ToolDomainRouteSource $source,
    ) {}
}
