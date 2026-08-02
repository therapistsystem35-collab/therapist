<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

final class GeminiInteractionsClient implements IGeminiInteractionsClient
{
    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        $modeLabel = $data->patientMode ? 'patient' : 'general';
        $page = $this->shortPageLabel($data->pageClass);
        $input = "mode={$modeLabel}; page={$page}\n{$data->message}";

        AiAssistantDebug::step('gemini.route.request', [
            'input' => $input,
        ]);

        $payload = [
            'model' => $this->model(),
            'input' => $input,
            'system_instruction' => ParseCapabilityRoute::systemInstruction(),
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => ParseCapabilityRoute::responseSchema(),
            ],
        ];

        $body = $this->postInteractions($payload, 'route');

        try {
            $route = $this->parseRouteResult($body);
            AiAssistantDebug::step('gemini.route.response', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
                'reject_code' => $route->rejectCode?->value,
                'raw_text' => $this->extractOutputText($body),
            ]);

            return $route;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step('gemini.route.parse_failed', [
                'message' => $e->getMessage(),
                'raw_text' => $this->extractOutputText($body),
            ]);

            throw $e;
        }
    }

    public function routeToolDomain(string $message): ToolDomainRouteResult
    {
        AiAssistantDebug::step('gemini.domain_route.request', [
            'input' => $message,
        ]);

        $payload = [
            'model' => $this->model(),
            'input' => trim($message),
            'system_instruction' => ParseToolDomainRoute::systemInstruction(),
            'response_format' => [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => ParseToolDomainRoute::responseSchema(),
            ],
        ];

        $body = $this->postInteractions($payload, 'domain_route');

        try {
            $text = $this->extractOutputText($body) ?? '';
            $route = ParseToolDomainRoute::fromAssistantText($text);
            AiAssistantDebug::step('gemini.domain_route.response', [
                'domain' => $route->domain->value,
                'confidence' => $route->confidence,
                'raw_text' => $text,
            ]);

            return $route;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step('gemini.domain_route.parse_failed', [
                'message' => $e->getMessage(),
                'raw_text' => $this->extractOutputText($body),
            ]);

            throw $e;
        }
    }

    public function startToolTurn(
        string $systemInstruction,
        string $userInput,
        array $tools,
        array $history = [],
    ): GeminiToolTurnResult {
        $input = $this->buildHistoryInput($history, $userInput);

        AiAssistantDebug::step('gemini.tool_start.request', [
            'user_input' => $userInput,
            'history_count' => count($history),
            'tools_count' => count($tools),
            'system_instruction_chars' => strlen($systemInstruction),
        ]);

        $payload = [
            'model' => $this->model(),
            'input' => $input,
            'system_instruction' => $systemInstruction,
            'tools' => $tools,
        ];

        $result = $this->parseToolTurnResult($this->postInteractions($payload, 'tool_start'));

        AiAssistantDebug::step('gemini.tool_start.response', [
            'interaction_id' => $result->interactionId,
            'status' => $result->status,
            'text' => $result->text,
            'function_calls' => array_map(
                static fn (ToolCallData $call): array => [
                    'id' => $call->id,
                    'name' => $call->name,
                    'arguments' => $call->arguments,
                ],
                $result->functionCalls,
            ),
        ]);

        return $result;
    }

    public function continueWithToolResults(
        string $previousInteractionId,
        array $functionResults,
        array $tools,
        string $systemInstruction,
    ): GeminiToolTurnResult {
        $input = [];

        foreach ($functionResults as $row) {
            /** @var ToolCallData $call */
            $call = $row['call'];
            $result = $row['result'];

            $input[] = [
                'type' => 'function_result',
                'name' => $call->name,
                'call_id' => $call->id,
                'result' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($result, JSON_THROW_ON_ERROR),
                    ],
                ],
            ];
        }

        AiAssistantDebug::step('gemini.tool_continue.request', [
            'previous_interaction_id' => $previousInteractionId,
            'function_results' => array_map(
                static function (array $row): array {
                    /** @var ToolCallData $call */
                    $call = $row['call'];

                    return [
                        'name' => $call->name,
                        'call_id' => $call->id,
                        'result' => $row['result'],
                    ];
                },
                $functionResults,
            ),
        ]);

        $payload = [
            'model' => $this->model(),
            'previous_interaction_id' => $previousInteractionId,
            'system_instruction' => $systemInstruction,
            'input' => $input,
        ];

        if ($tools !== []) {
            $payload['tools'] = $tools;
        }

        $turn = $this->parseToolTurnResult($this->postInteractions($payload, 'tool_continue'));

        AiAssistantDebug::step('gemini.tool_continue.response', [
            'interaction_id' => $turn->interactionId,
            'status' => $turn->status,
            'text' => $turn->text,
            'function_calls' => array_map(
                static fn (ToolCallData $call): array => [
                    'id' => $call->id,
                    'name' => $call->name,
                    'arguments' => $call->arguments,
                ],
                $turn->functionCalls,
            ),
        ]);

        return $turn;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function parseRouteResult(array $body): CapabilityRouteResult
    {
        $text = $this->extractOutputText($body);

        if ($text === null || $text === '') {
            throw new GeminiInteractionException('Gemini Interactions response contained no output text.');
        }

        return ParseCapabilityRoute::fromJsonString($text);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function parseToolTurnResult(array $body): GeminiToolTurnResult
    {
        $interactionId = isset($body['id']) && is_string($body['id']) ? $body['id'] : '';
        $status = isset($body['status']) && is_string($body['status']) ? $body['status'] : 'completed';
        $functionCalls = $this->extractFunctionCalls($body);
        $text = $this->extractOutputText($body);

        return new GeminiToolTurnResult(
            interactionId: $interactionId,
            status: $status,
            text: $text,
            functionCalls: $functionCalls,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postInteractions(array $payload, string $phase = 'interactions'): array
    {
        $apiKey = (string) config('ai-assistant.gemini.api_key', '');
        $baseUrl = rtrim((string) config('ai-assistant.gemini.base_url'), '/');
        $timeout = (int) config('ai-assistant.gemini.timeout', 30);
        $apiRevision = (string) config('ai-assistant.gemini.api_revision', '2026-05-20');

        if ($apiKey === '') {
            throw new GeminiInteractionException('Gemini API key is not configured.');
        }

        $started = hrtime(true);
        AiAssistantDebug::step('gemini.http.start', [
            'phase' => $phase,
            'model' => $payload['model'] ?? null,
            'has_tools' => isset($payload['tools']),
            'has_previous' => isset($payload['previous_interaction_id']),
        ]);

        try {
            /** @var Response $response */
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
                'Api-Revision' => $apiRevision,
            ])
                ->timeout($timeout)
                ->acceptJson()
                ->post($baseUrl.'/interactions', $payload);
        } catch (ConnectionException $e) {
            AiAssistantDebug::step('gemini.http.connection_failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException('Gemini Interactions request failed to connect.', null, $e);
        } catch (Throwable $e) {
            AiAssistantDebug::step('gemini.http.failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException('Gemini Interactions request failed.', null, $e);
        }

        $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

        if (! $response->successful()) {
            AiAssistantDebug::step('gemini.http.error', [
                'phase' => $phase,
                'duration_ms' => $durationMs,
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new GeminiInteractionException(
                sprintf('Gemini Interactions returned HTTP %d.', $response->status()),
                $response->status(),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        $usage = ParseLlmUsage::fromGemini($body);
        $accumulator = app(LlmUsageAccumulator::class);
        $accumulator->add($usage);

        AiAssistantDebug::step('gemini.http.ok', [
            'phase' => $phase,
            'duration_ms' => $durationMs,
            'http_status' => $response->status(),
            'interaction_id' => $body['id'] ?? null,
            'status' => $body['status'] ?? null,
            'domain' => $accumulator->toolDomain(),
            'tools_loaded' => $accumulator->toolsLoaded(),
            'prompt_tokens' => $usage->promptTokens,
            'completion_tokens' => $usage->completionTokens,
            'total_tokens' => $usage->totalTokens,
        ]);

        return $body;
    }

    private function model(): string
    {
        return (string) config('ai-assistant.gemini.model');
    }

    private function shortPageLabel(string $pageClass): string
    {
        if ($pageClass === '') {
            return '-';
        }

        $base = class_basename($pageClass);

        return $base !== '' ? $base : '-';
    }

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return list<array<string, mixed>>|string
     */
    private function buildHistoryInput(array $history, string $userInput): array|string
    {
        if ($history === []) {
            return $userInput;
        }

        $steps = [];

        foreach ($history as $message) {
            $role = $message['role'] ?? '';
            $text = $message['text'] ?? '';

            if (! is_string($text) || $text === '') {
                continue;
            }

            if ($role === 'user') {
                $steps[] = [
                    'type' => 'user_input',
                    'content' => [['type' => 'text', 'text' => $text]],
                ];
            } elseif ($role === 'assistant') {
                $steps[] = [
                    'type' => 'model_output',
                    'content' => [['type' => 'text', 'text' => $text]],
                ];
            }
        }

        $steps[] = [
            'type' => 'user_input',
            'content' => [['type' => 'text', 'text' => $userInput]],
        ];

        return $steps;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<ToolCallData>
     */
    private function extractFunctionCalls(array $body): array
    {
        $steps = $body['steps'] ?? null;

        if (! is_array($steps)) {
            return [];
        }

        $calls = [];

        foreach ($steps as $step) {
            if (! is_array($step) || ($step['type'] ?? null) !== 'function_call') {
                continue;
            }

            $name = $step['name'] ?? null;
            $id = $step['id'] ?? $step['call_id'] ?? null;
            $arguments = $step['arguments'] ?? [];

            if (! is_string($name) || $name === '') {
                continue;
            }

            if (! is_string($id) || $id === '') {
                $id = 'call_'.count($calls);
            }

            if (! is_array($arguments)) {
                $arguments = [];
            }

            /** @var array<string, mixed> $arguments */
            $calls[] = new ToolCallData($id, $name, $arguments);
        }

        return $calls;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractOutputText(array $body): ?string
    {
        if (isset($body['output_text']) && is_string($body['output_text']) && $body['output_text'] !== '') {
            return trim($body['output_text']);
        }

        $steps = $body['steps'] ?? null;

        if (! is_array($steps)) {
            return null;
        }

        for ($i = count($steps) - 1; $i >= 0; $i--) {
            $step = $steps[$i];

            if (! is_array($step) || ($step['type'] ?? null) !== 'model_output') {
                continue;
            }

            $content = $step['content'] ?? null;

            if (! is_array($content)) {
                continue;
            }

            foreach ($content as $part) {
                if (! is_array($part)) {
                    continue;
                }

                if (($part['type'] ?? null) === 'text' && isset($part['text']) && is_string($part['text'])) {
                    return trim($part['text']);
                }
            }
        }

        return null;
    }
}
