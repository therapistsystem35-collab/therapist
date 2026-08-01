<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Services;

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;

interface IAiOrchestrator
{
    public function handle(CopilotMessageData $data): CopilotReplyData;
}
