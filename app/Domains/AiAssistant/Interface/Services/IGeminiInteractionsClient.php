<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Services;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;

interface IGeminiInteractionsClient
{
    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult;
}
