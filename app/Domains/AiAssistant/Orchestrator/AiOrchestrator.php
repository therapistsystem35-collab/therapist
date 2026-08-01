<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Orchestrator;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;

final class AiOrchestrator implements IAiOrchestrator
{
    /**
     * @param  array<string, ICopilotCapability>  $capabilities
     */
    public function __construct(
        private readonly IGeminiInteractionsClient $gemini,
        private readonly array $capabilities,
    ) {}

    public function handle(CopilotMessageData $data): CopilotReplyData
    {
        $route = $this->gemini->routeCapability($data);

        $minConfidence = (float) config('ai-assistant.min_route_confidence', 0.5);

        if ($route->confidence < $minConfidence) {
            $route = new CapabilityRouteResult(CopilotCapability::Reject, $route->confidence);
        }

        return $this->dispatch($data, $route);
    }

    private function dispatch(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        $handler = $this->capabilities[$route->capability->value] ?? null;

        if ($handler === null) {
            return $this->rejectFallback($data, $route->confidence);
        }

        return $handler->handle($data, $route);
    }

    private function rejectFallback(CopilotMessageData $data, float $confidence): CopilotReplyData
    {
        $route = new CapabilityRouteResult(CopilotCapability::Reject, $confidence);
        $handler = $this->capabilities[CopilotCapability::Reject->value] ?? null;

        if ($handler === null) {
            return new CopilotReplyData(
                capability: CopilotCapability::Reject,
                confidence: $confidence,
                text: 'I can only help with Therapist Management System tasks.',
            );
        }

        return $handler->handle($data, $route);
    }
}
