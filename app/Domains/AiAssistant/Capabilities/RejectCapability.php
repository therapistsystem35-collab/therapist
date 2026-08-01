<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;

final class RejectCapability implements ICopilotCapability
{
    public const REFUSAL_TEXT = "I'm designed to assist with the Therapist Management System, patient information, system navigation, and approved medical knowledge. I can't help with unrelated topics.";

    public function capability(): CopilotCapability
    {
        return CopilotCapability::Reject;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        return new CopilotReplyData(
            capability: CopilotCapability::Reject,
            confidence: $route->confidence,
            text: self::REFUSAL_TEXT,
        );
    }
}
