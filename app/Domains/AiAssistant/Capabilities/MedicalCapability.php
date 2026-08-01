<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;

final class MedicalCapability implements ICopilotCapability
{
    public function capability(): CopilotCapability
    {
        return CopilotCapability::Medical;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        return new CopilotReplyData(
            capability: $route->capability,
            confidence: $route->confidence,
            text: 'Medical Knowledge capability is not wired yet (Phase 4). Approved clinic knowledge answers will land here.',
        );
    }
}
