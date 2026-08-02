<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

use App\Domains\AiAssistant\Capabilities\RejectCapability;
use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\CopilotReplyData;
use App\Domains\AiAssistant\DTO\CopilotTurnData;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\DTO\ToolExecutionContext;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Enums\RejectCapabilitySource;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;
use App\Domains\AiAssistant\Support\CapCopilotHistory;
use App\Domains\AiAssistant\Support\CompactToolPayload;
use App\Domains\AiAssistant\Support\CopilotChatText;
use App\Domains\AiAssistant\Support\CopilotPageContext;
use App\Domains\AiAssistant\Support\DetectBulkExportIntent;
use App\Domains\AiAssistant\Support\DetectMutationIntent;
use App\Domains\AiAssistant\Support\InjectPageContextHints;
use App\Domains\AiAssistant\Support\ParsePseudoToolCalls;
use App\Domains\AiAssistant\Support\ToolNameAlias;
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

        if (DetectMutationIntent::matches($data->message)) {
            return RejectCapability::refuse(
                code: RejectCode::Mutation,
                confidence: $route->confidence,
                source: RejectCapabilitySource::Database,
                therapistId: $data->therapistId,
                message: $data->message,
            );
        }

        if (DetectBulkExportIntent::matches($data->message)) {
            return RejectCapability::refuse(
                code: RejectCode::OtherOfftopic,
                confidence: $route->confidence,
                source: RejectCapabilitySource::Database,
                therapistId: $data->therapistId,
                message: $data->message,
            );
        }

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
        $history = CapCopilotHistory::cap($turn->history);

        AiAssistantDebug::step('database.tool_loop.start', [
            'user_input' => $userInput,
            'tools_count' => count($tools),
            'history_count' => count($history),
        ]);

        app(AiAssistantToolProgress::class)->checkpoint('Choosing what to look up…');

        $result = $this->gemini->startToolTurn(
            systemInstruction: $system,
            userInput: $userInput,
            tools: $tools,
            history: $history,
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

            // Keep tools available while we still have budget — Workers AI models often
            // invent text tool-calls when tools are omitted on continue.
            $allowMoreTools = ($roundTrips + 1) < self::MAX_ROUND_TRIPS
                && $toolExecutions < self::MAX_TOOL_EXECUTIONS;
            $continueTools = ($allowMoreTools || config('ai-assistant.tool_continue_with_tools', false))
                ? $tools
                : [];

            $result = $this->gemini->continueWithToolResults(
                previousInteractionId: $result->interactionId,
                functionResults: $functionResults,
                tools: $continueTools,
                systemInstruction: $system,
            );
            $roundTrips++;
            $lastText = $result->text ?? $lastText;
        }

        // Safety: never show raw <|tool_call|> markup to the therapist.
        if (is_string($lastText) && ParsePseudoToolCalls::isOnlyToolMarkup($lastText)) {
            $lastText = null;
        } elseif (is_string($lastText)) {
            $lastText = ParsePseudoToolCalls::stripMarkup($lastText);
        }

        AiAssistantDebug::step('database.tool_loop.done', [
            'tool_executions' => $toolExecutions,
            'round_trips' => $roundTrips,
            'final_text' => is_string($lastText) ? $lastText : null,
        ]);

        if (is_string($lastText) && trim($lastText) !== '') {
            return CopilotChatText::normalize($lastText);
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
            $toolName = ToolNameAlias::resolve($call->name);

            if (! $this->registry->has($toolName)) {
                $error = 'not_found_or_forbidden';

                return ['error' => 'not_found_or_forbidden'];
            }

            $tool = $this->registry->get($toolName);
            app(AiAssistantToolProgress::class)->toolStarted($toolName);
            $arguments = InjectPageContextHints::merge($call->arguments, $turn->pageContext);
            $ctx = new ToolExecutionContext(
                therapistId: $turn->therapistId,
                pageContext: $turn->pageContext,
            );
            $payload = $tool->execute($arguments, $ctx);
            $payload = CompactToolPayload::compact($payload);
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
            ."\nMsg:\n".$turn->message;
    }
}
