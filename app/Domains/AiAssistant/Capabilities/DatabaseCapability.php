<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;

final class DatabaseCapability implements ICopilotCapability
{
    public function capability(): CopilotCapability
    {
        return CopilotCapability::Database;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        return new CopilotReplyData(
            capability: $route->capability,
            confidence: $route->confidence,
            text: 'Database capability is not wired yet (Phase 2). I will answer practice data questions through authorized tools soon.',
        );
    }
}
