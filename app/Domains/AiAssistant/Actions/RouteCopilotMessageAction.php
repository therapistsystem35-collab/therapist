<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;

final class RouteCopilotMessageAction
{
    public function __construct(
        private readonly IAiOrchestrator $orchestrator,
    ) {}

    public function execute(CopilotMessageData $data): CopilotReplyData
    {
        return $this->orchestrator->handle($data);
    }
}
