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
use App\Domains\AiAssistant\Enums\CopilotResponseStrategy;
use App\Domains\AiAssistant\Enums\RejectCapabilitySource;
use App\Domains\AiAssistant\Enums\RejectCode;
use App\Domains\AiAssistant\Enums\ToolProfile;
use App\Domains\AiAssistant\Enums\ToolResultMode;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\ICopilotCapability;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use App\Domains\AiAssistant\Support\AiAssistantDebug;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;
use App\Domains\AiAssistant\Support\CapCopilotHistory;
use App\Domains\AiAssistant\Support\CopilotChatText;
use App\Domains\AiAssistant\Support\CopilotPageContext;
use App\Domains\AiAssistant\Support\DetectAskShape;
use App\Domains\AiAssistant\Support\DetectBulkExportIntent;
use App\Domains\AiAssistant\Support\DetectMutationIntent;
use App\Domains\AiAssistant\Support\DetectToolProfile;
use App\Domains\AiAssistant\Support\EstimateTokenCount;
use App\Domains\AiAssistant\Support\FormatDirectToolReply;
use App\Domains\AiAssistant\Support\InjectPageContextHints;
use App\Domains\AiAssistant\Support\LlmUsageAccumulator;
use App\Domains\AiAssistant\Support\ParsePseudoToolCalls;
use App\Domains\AiAssistant\Support\ResolveToolDomain;
use App\Domains\AiAssistant\Support\ToolNameAlias;
use App\Domains\AiAssistant\Support\ToolProfileManifest;
use App\Domains\AiAssistant\Support\ToolResultBudget;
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
        private readonly ResolveToolDomain $resolveToolDomain,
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
        $routingMessage = $turn->messageForRouting();
        $domainRoute = $this->resolveToolDomain->resolve($routingMessage);
        $domain = $domainRoute->domain;
        $profile = DetectAskShape::wantsCount($routingMessage)
            ? ToolProfile::Basic
            : DetectToolProfile::match($routingMessage, $domain);
        $resultMode = $profile === ToolProfile::Detailed
            ? ToolResultMode::Details
            : ToolResultMode::Summary;
        $toolNames = ToolProfileManifest::tools($domain, $profile);
        $tools = $this->registry->declarationsForNames($toolNames);
        $system = DatabaseSystemPrompt::text($domain, $profile);
        $userInput = $this->composeUserInput($turn);
        // Follow-up expand already injects prior context into the user message.
        $history = $turn->routingMessage !== ''
            ? []
            : CapCopilotHistory::cap($turn->history);

        $usage = app(LlmUsageAccumulator::class);
        $usage->setToolDomain($domain->value);
        $usage->setToolProfile($profile->value);
        $usage->noteToolsLoaded(count($tools));
        $usage->noteToolSchemaTokens(EstimateTokenCount::fromJson($tools));
        $usage->setResponseStrategy(CopilotResponseStrategy::Llm);

        AiAssistantDebug::step('database.tool_loop.start', [
            'user_input' => $userInput,
            'tools_count' => count($tools),
            'tool_domain' => $domain->value,
            'tool_profile' => $profile->value,
            'domain_source' => $domainRoute->source->value,
            'domain_confidence' => $domainRoute->confidence,
            'tool_schema_tokens' => $usage->toolSchemaTokens(),
            'history_count' => count($history),
        ]);

        AiAssistantDebug::step('database.token_snapshot', [
            'domain' => $domain->value,
            'profile' => $profile->value,
            'tools' => count($tools),
            'phase' => 'start',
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
        $loadedNames = array_column($tools, 'name');

        while ($result->hasFunctionCalls() && $toolExecutions < self::MAX_TOOL_EXECUTIONS && $roundTrips < self::MAX_ROUND_TRIPS) {
            $functionResults = [];

            foreach ($result->functionCalls as $call) {
                if ($toolExecutions >= self::MAX_TOOL_EXECUTIONS) {
                    break;
                }

                $resolved = ToolNameAlias::resolve($call->name);
                if (! in_array($resolved, $loadedNames, true)) {
                    AiAssistantDebug::step('database.tool.out_of_domain', [
                        'requested' => $call->name,
                        'resolved' => $resolved,
                        'domain' => $domain->value,
                        'profile' => $profile->value,
                    ]);

                    $functionResults[] = [
                        'call' => $call,
                        'result' => ['error' => 'tool_not_available'],
                    ];
                    $toolExecutions++;

                    continue;
                }

                $functionResults[] = [
                    'call' => $call,
                    'result' => $this->executeTool($call, $turn, $resultMode),
                ];
                $toolExecutions++;
            }

            if ($functionResults === []) {
                break;
            }

            $direct = $this->tryDirectReply($functionResults, $roundTrips, $turn);
            if ($direct !== null) {
                $usage->setResponseStrategy(CopilotResponseStrategy::Direct);

                AiAssistantDebug::step('database.tool_loop.done', [
                    'tool_executions' => $toolExecutions,
                    'round_trips' => $roundTrips,
                    'tool_domain' => $domain->value,
                    'tool_profile' => $profile->value,
                    'tools_loaded' => $usage->toolsLoaded(),
                    'tool_schema_tokens' => $usage->toolSchemaTokens(),
                    'tool_result_tokens' => $usage->toolResultTokens(),
                    'llm_calls' => $usage->llmCalls(),
                    'response_strategy' => CopilotResponseStrategy::Direct->value,
                    'final_text' => $direct,
                ]);

                return CopilotChatText::normalize($direct);
            }

            if ($result->interactionId === '') {
                break;
            }

            AiAssistantDebug::step('database.tool_loop.continue', [
                'round_trip' => $roundTrips + 1,
                'tool_executions' => $toolExecutions,
            ]);

            app(AiAssistantToolProgress::class)->checkpoint('Writing your answer…');

            $continueTools = config('ai-assistant.tool_continue_with_tools', false)
                ? $tools
                : [];

            if ($continueTools !== []) {
                $usage->noteToolsLoaded(count($continueTools));
            }

            $result = $this->gemini->continueWithToolResults(
                previousInteractionId: $result->interactionId,
                functionResults: $functionResults,
                tools: $continueTools,
                systemInstruction: $system,
            );
            $roundTrips++;
            $lastText = $result->text ?? $lastText;
        }

        if (is_string($lastText) && ParsePseudoToolCalls::isOnlyToolMarkup($lastText)) {
            $lastText = null;
        } elseif (is_string($lastText)) {
            $lastText = ParsePseudoToolCalls::stripMarkup($lastText);
        }

        AiAssistantDebug::step('database.tool_loop.done', [
            'tool_executions' => $toolExecutions,
            'round_trips' => $roundTrips,
            'tool_domain' => $domain->value,
            'tool_profile' => $profile->value,
            'tools_loaded' => $usage->toolsLoaded(),
            'tool_schema_tokens' => $usage->toolSchemaTokens(),
            'tool_result_tokens' => $usage->toolResultTokens(),
            'llm_calls' => $usage->llmCalls(),
            'response_strategy' => $usage->responseStrategy()->value,
            'final_text' => is_string($lastText) ? $lastText : null,
        ]);

        if (is_string($lastText) && trim($lastText) !== '') {
            return CopilotChatText::normalize($lastText);
        }

        return self::UNAVAILABLE;
    }

    /**
     * @param  list<array{call: ToolCallData, result: array<string, mixed>}>  $functionResults
     */
    private function tryDirectReply(array $functionResults, int $roundTrips, CopilotTurnData $turn): ?string
    {
        if ($roundTrips !== 0 || count($functionResults) !== 1) {
            return null;
        }

        $call = $functionResults[0]['call'];
        $payload = $functionResults[0]['result'];
        $toolName = ToolNameAlias::resolve($call->name);

        return FormatDirectToolReply::format($toolName, $payload, $turn->messageForRouting());
    }

    /**
     * @return array<string, mixed>
     */
    private function executeTool(ToolCallData $call, CopilotTurnData $turn, ToolResultMode $mode): array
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
            $payload = ToolResultBudget::apply($toolName, $payload, $mode);
            app(LlmUsageAccumulator::class)->addToolResultTokens(EstimateTokenCount::fromJson($payload));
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
