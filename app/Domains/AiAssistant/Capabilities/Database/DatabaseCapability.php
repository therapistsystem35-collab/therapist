<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\DTO\CopilotTurnData;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;
use App\Domains\AiAssistant\Support\CopilotPageContext;
use App\Domains\AiAssistant\Support\InjectPageContextHints;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

final class DatabaseCapability implements ICopilotCapability
{
    private const MAX_TOOL_EXECUTIONS = 5;

    private const MAX_ROUND_TRIPS = 3;

    private const UNAVAILABLE = 'Copilot is temporarily unavailable. Please try again in a moment.';

    public function __construct(
        private readonly IGeminiInteractionsClient $gemini,
        private readonly DatabaseToolRegistry $registry,
    ) {}

    public function capability(): CopilotCapability
    {
        return CopilotCapability::Database;
    }

    public function handle(CopilotMessageData $data, CapabilityRouteResult $route): CopilotReplyData
    {
        AiAssistantDebug::step('database.handle.start', [
            'prompt' => $data->message,
            'confidence' => $route->confidence,
        ]);

        $turn = CopilotTurnData::fromMessageData($data);

        try {
            $text = $this->runToolLoop($turn);
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step('database.handle.gemini_exception', [
                'message' => $e->getMessage(),
            ]);
            report($e);

            return new CopilotReplyData(
                capability: $route->capability,
                confidence: $route->confidence,
                text: self::UNAVAILABLE,
            );
        } catch (Throwable $e) {
            AiAssistantDebug::step('database.handle.exception', [
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);
            report($e);

            return new CopilotReplyData(
                capability: $route->capability,
                confidence: $route->confidence,
                text: self::UNAVAILABLE,
            );
        }

        AiAssistantDebug::step('database.handle.done', [
            'reply' => $text,
        ]);

        return new CopilotReplyData(
            capability: $route->capability,
            confidence: $route->confidence,
            text: $text,
        );
    }

    private function runToolLoop(CopilotTurnData $turn): string
    {
        $tools = $this->registry->geminiToolDeclarations();
        $system = DatabaseSystemPrompt::text();
        $userInput = $this->composeUserInput($turn);

        AiAssistantDebug::step('database.tool_loop.start', [
            'user_input' => $userInput,
            'tools_count' => count($tools),
        ]);

        app(AiAssistantToolProgress::class)->checkpoint('Choosing what to look up…');

        $result = $this->gemini->startToolTurn(
            systemInstruction: $system,
            userInput: $userInput,
            tools: $tools,
            history: $turn->history,
        );

        $toolExecutions = 0;
        $roundTrips = 0;
        $lastText = $result->text;

        while ($result->hasFunctionCalls() && $toolExecutions < self::MAX_TOOL_EXECUTIONS && $roundTrips < self::MAX_ROUND_TRIPS) {
            $functionResults = [];

            foreach ($result->functionCalls as $call) {
                if ($toolExecutions >= self::MAX_TOOL_EXECUTIONS) {
                    break;
                }

                $functionResults[] = [
                    'call' => $call,
                    'result' => $this->executeTool($call, $turn),
                ];
                $toolExecutions++;
            }

            if ($functionResults === []) {
                break;
            }

            if ($result->interactionId === '') {
                break;
            }

            AiAssistantDebug::step('database.tool_loop.continue', [
                'round_trip' => $roundTrips + 1,
                'tool_executions' => $toolExecutions,
            ]);

            app(AiAssistantToolProgress::class)->checkpoint('Writing your answer…');

            $result = $this->gemini->continueWithToolResults(
                previousInteractionId: $result->interactionId,
                functionResults: $functionResults,
                tools: $tools,
                systemInstruction: $system,
            );
            $roundTrips++;
            $lastText = $result->text ?? $lastText;
        }

        AiAssistantDebug::step('database.tool_loop.done', [
            'tool_executions' => $toolExecutions,
            'round_trips' => $roundTrips,
            'final_text' => is_string($lastText) ? $lastText : null,
        ]);

        if (is_string($lastText) && trim($lastText) !== '') {
            return trim($lastText);
        }

        return self::UNAVAILABLE;
    }

    /**
     * @return array<string, mixed>
     */
    private function executeTool(ToolCallData $call, CopilotTurnData $turn): array
    {
        $started = hrtime(true);
        $ok = false;
        $error = null;

        AiAssistantDebug::step('database.tool.call', [
            'tool' => $call->name,
            'call_id' => $call->id,
            'arguments' => $call->arguments,
        ]);

        try {
            if (! $this->registry->has($call->name)) {
                $error = 'not_found_or_forbidden';

                return ['error' => 'not_found_or_forbidden'];
            }

            $tool = $this->registry->get($call->name);
            app(AiAssistantToolProgress::class)->toolStarted($call->name);
            $arguments = InjectPageContextHints::merge($call->arguments, $turn->pageContext);
            $ctx = new ToolExecutionContext(
                therapistId: $turn->therapistId,
                pageContext: $turn->pageContext,
            );
            $payload = $tool->execute($arguments, $ctx);
            $ok = ! isset($payload['error']);

            AiAssistantDebug::step('database.tool.result', [
                'tool' => $call->name,
                'ok' => $ok,
                'result' => $payload,
            ]);

            return $payload;
        } catch (InvalidArgumentException) {
            $error = 'not_found_or_forbidden';

            return ['error' => 'not_found_or_forbidden'];
        } catch (Throwable $e) {
            report($e);
            $error = 'validation';

            return ['error' => 'not_found_or_forbidden'];
        } finally {
            $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

            Log::info('ai_assistant.tool', array_filter([
                'tool' => $call->name,
                'therapist_id' => $turn->therapistId,
                'ok' => $ok,
                'duration_ms' => $durationMs,
                'error' => $error,
            ], static fn (mixed $v): bool => $v !== null));
        }
    }

    private function composeUserInput(CopilotTurnData $turn): string
    {
        return CopilotPageContext::toPromptBlurb($turn->pageContext)
            ."\n\nTherapist message:\n".$turn->message;
    }
}
