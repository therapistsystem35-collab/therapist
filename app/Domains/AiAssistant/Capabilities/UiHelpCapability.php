<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;

final class UiHelpCapability implements ICopilotCapability
{
    public function capability(): CopilotCapability
    {
        return CopilotCapability::UiHelp;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        return new CopilotReplyData(
            capability: $route->capability,
            confidence: $route->confidence,
            text: 'UI Help capability is not wired yet (Phase 3). Navigation guidance from application metadata is coming next.',
        );
    }
}
