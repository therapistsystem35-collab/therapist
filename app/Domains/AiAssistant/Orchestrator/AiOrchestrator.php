<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Orchestrator;

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCapabilitySource;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Interface\Services\IAiOrchestrator;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;
use App\Domains\AiAssistant\Support\CopilotChatText;
use App\Domains\AiAssistant\Support\DetectDatabaseIntent;
use App\Domains\AiAssistant\Support\DetectGreetingIntent;
use App\Domains\AiAssistant\Support\DetectJailbreakIntent;
use App\Domains\AiAssistant\Support\ExpandFollowUpMessage;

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

        if (DetectJailbreakIntent::matches($data->message)) {
            $progress->checkpoint('Preparing a reply…');

            AiAssistantDebug::step('orchestrator.jailbreak', [
                'reject_code' => RejectCode::Jailbreak->value,
                'therapist_id' => $data->therapistId,
            ]);

            $reply = RejectCapability::refuse(
                code: RejectCode::Jailbreak,
                confidence: 1.0,
                source: RejectCapabilitySource::Orchestrator,
                therapistId: $data->therapistId,
                message: $data->message,
            );

            $reply = new CopilotReplyData(
                capability: $reply->capability,
                confidence: $reply->confidence,
                text: CopilotChatText::normalize($reply->text),
            );

            AiAssistantDebug::step('orchestrator.done', [
                'capability' => $reply->capability->value,
                'confidence' => $reply->confidence,
                'reply' => $reply->text,
                'reject_code' => RejectCode::Jailbreak->value,
            ]);

            return $reply;
        }

        // Greetings / thanks / bye — no LLM. Do not steal affirmations that need follow-up expand.
        $isGreeting = DetectGreetingIntent::matches($data->message);
        $affirmationWithHistory = ExpandFollowUpMessage::isAffirmation($data->message) && $data->history !== [];

        if ($isGreeting && ! $affirmationWithHistory) {
            $progress->checkpoint('Preparing a reply…');
            $text = DetectGreetingIntent::reply($data->message);

            AiAssistantDebug::step('orchestrator.greeting', [
                'therapist_id' => $data->therapistId,
                'reply' => $text,
            ]);

            $reply = new CopilotReplyData(
                capability: CopilotCapability::Reject,
                confidence: 1.0,
                text: CopilotChatText::normalize($text),
            );

            AiAssistantDebug::step('orchestrator.done', [
                'capability' => $reply->capability->value,
                'confidence' => $reply->confidence,
                'reply' => $reply->text,
                'reject_code' => null,
                'source' => 'greeting',
            ]);

            return $reply;
        }

        $progress->checkpoint('Deciding how to help…');

        $originalMessage = $data->message;
        $expanded = ExpandFollowUpMessage::expand($originalMessage, $data->history);
        $followUpExpanded = $expanded !== $originalMessage;

        if ($followUpExpanded) {
            $routingSubject = ExpandFollowUpMessage::routingSubject($originalMessage, $data->history);

            AiAssistantDebug::step('orchestrator.follow_up_expanded', [
                'prompt' => $originalMessage,
                'expanded' => $expanded,
                'routing_subject' => $routingSubject,
            ]);

            $data = new CopilotMessageData(
                therapistId: $data->therapistId,
                message: $expanded,
                pageClass: $data->pageClass,
                patientMode: $data->patientMode,
                pageContext: $data->pageContext,
                history: $data->history,
                chatSessionId: $data->chatSessionId,
                routingMessage: $routingSubject,
            );
        }

        if (DetectDatabaseIntent::matches($data->messageForRouting()) || $followUpExpanded) {
            $route = new CapabilityRouteResult(CopilotCapability::Database, 0.95);

            AiAssistantDebug::step('orchestrator.route.result', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
                'reject_code' => null,
                'source' => $followUpExpanded ? 'follow_up' : 'database_intent',
            ]);
        } else {
            $route = $this->gemini->routeCapability($data);

            $minConfidence = (float) config('ai-assistant.min_route_confidence', 0.5);
            $accepted = $route->confidence >= $minConfidence;

            if (! $accepted) {
                AiAssistantDebug::step('orchestrator.route.low_confidence', [
                    'capability' => $route->capability->value,
                    'confidence' => $route->confidence,
                    'min_confidence' => $minConfidence,
                    'reject_code' => RejectCode::OtherOfftopic->value,
                ]);
                $route = new CapabilityRouteResult(
                    CopilotCapability::Reject,
                    $route->confidence,
                    RejectCode::OtherOfftopic,
                );
            } else {
                AiAssistantDebug::step('orchestrator.route.result', [
                    'capability' => $route->capability->value,
                    'confidence' => $route->confidence,
                    'reject_code' => $route->rejectCode?->value,
                ]);
            }
        }

        $progress->checkpoint($this->capabilityCheckpoint($route->capability));

        AiAssistantDebug::step('orchestrator.dispatch', [
            'capability' => $route->capability->value,
            'reject_code' => $route->rejectCode?->value,
        ]);

        $reply = $this->dispatch($data, $route);
        $reply = new CopilotReplyData(
            capability: $reply->capability,
            confidence: $reply->confidence,
            text: CopilotChatText::normalize($reply->text),
        );

        AiAssistantDebug::step('orchestrator.done', [
            'capability' => $reply->capability->value,
            'confidence' => $reply->confidence,
            'reply' => $reply->text,
            'reject_code' => $route->rejectCode?->value,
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
        $route = new CapabilityRouteResult(
            CopilotCapability::Reject,
            $confidence,
            RejectCode::OtherOfftopic,
        );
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
