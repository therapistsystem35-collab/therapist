<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Services;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;

interface ICopilotCapability
{
    public function capability(): CopilotCapability;

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData;
}
