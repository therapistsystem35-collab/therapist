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
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;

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
        $progress = app(AiAssistantToolProgress::class);
        $progress->checkpoint('Understanding your question…');

        AiAssistantDebug::step('orchestrator.route.start', [
            'prompt' => $data->message,
            'therapist_id' => $data->therapistId,
            'patient_mode' => $data->patientMode,
            'page' => $data->pageClass,
        ]);

        $progress->checkpoint('Deciding how to help…');
        $route = $this->gemini->routeCapability($data);

        $minConfidence = (float) config('ai-assistant.min_route_confidence', 0.5);
        $accepted = $route->confidence >= $minConfidence;

        if (! $accepted) {
            AiAssistantDebug::step('orchestrator.route.low_confidence', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
                'min_confidence' => $minConfidence,
            ]);
            $route = new CapabilityRouteResult(CopilotCapability::Reject, $route->confidence);
        } else {
            AiAssistantDebug::step('orchestrator.route.result', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
            ]);
        }

        $progress->checkpoint($this->capabilityCheckpoint($route->capability));

        AiAssistantDebug::step('orchestrator.dispatch', [
            'capability' => $route->capability->value,
        ]);

        $reply = $this->dispatch($data, $route);

        AiAssistantDebug::step('orchestrator.done', [
            'capability' => $reply->capability->value,
            'confidence' => $reply->confidence,
            'reply' => $reply->text,
        ]);

        return $reply;
    }

    private function capabilityCheckpoint(CopilotCapability $capability): string
    {
        return match ($capability) {
            CopilotCapability::Database => 'Checking your practice data…',
            CopilotCapability::UiHelp => 'Looking up how to use TheraLink…',
            CopilotCapability::Medical => 'Checking clinical knowledge…',
            CopilotCapability::Reject => 'Preparing a reply…',
        };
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
