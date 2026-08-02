<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class ToolExecutionContext
{
    public function __construct(
        public int $therapistId,
        public CopilotPageContextData $pageContext = new CopilotPageContextData(),
    ) {}
}
