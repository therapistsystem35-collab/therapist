<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolCallData;
use App\Domains\AiAssistant\Enums\CopilotCapability;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * OpenRouter Chat Completions adapter (OpenAI-compatible) behind IGeminiInteractionsClient.
 */
final class OpenRouterChatClient implements IGeminiInteractionsClient
{
    private const ROUTER_SYSTEM_INSTRUCTION = <<<'PROMPT'
You are the capability router for TheraLink Therapist Copilot — a domain-specific assistant for a physiotherapy management system.

Choose exactly one capability for the therapist's message:

- database: questions about the therapist's own patients, appointments, sessions, exercises, reports, or practice statistics stored in the system
- ui_help: how to navigate or use the TheraLink application (where to click, how to create a case, find the calendar, etc.)
- medical: limited clinical knowledge questions about conditions, rehab themes, exercises, or protocols (generic knowledge — not inventing patient-specific advice from memory)
- reject: anything outside scope (general knowledge, weather, politics, programming, finance, entertainment, legal advice, creating/updating/deleting records, or unrelated chat). Short greetings like "hi" / "hello" also map here — a friendly welcome is applied automatically.

Respond with JSON only: {"capability":"<one of: database, ui_help, medical, reject>","confidence":<0 to 1>}. Prefer reject when unsure.
PROMPT;

    public function __construct(
        private readonly OpenRouterConversationStore $conversations,
    ) {}

    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        $modeLabel = $data->patientMode ? 'patient' : 'general';
        $userContent = sprintf(
            "Therapist context: mode=%s; current_page=%s\n\nMessage:\n%s",
            $modeLabel,
            $data->pageClass !== '' ? $data->pageClass : '(unknown)',
            $data->message,
        );

        AiAssistantDebug::step('openrouter.route.request', [
            'input' => $userContent,
        ]);

        $body = $this->postChatCompletions([
            'model' => $this->model(),
            'messages' => [
                ['role' => 'system', 'content' => self::ROUTER_SYSTEM_INSTRUCTION],
                ['role' => 'user', 'content' => $userContent],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0,
        ], 'route');

        $text = $this->extractAssistantText($body);

        try {
            $route = $this->parseRouteJson($text);
            AiAssistantDebug::step('openrouter.route.response', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
                'raw_text' => $text,
            ]);

            return $route;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step('openrouter.route.parse_failed', [
                'message' => $e->getMessage(),
                'raw_text' => $text,
            ]);

            return new CapabilityRouteResult(CopilotCapability::Reject, 0.0);
        }
    }

    public function startToolTurn(
        string $systemInstruction,
        string $userInput,
        array $tools,
        array $history = [],
    ): GeminiToolTurnResult {
        $messages = [
            ['role' => 'system', 'content' => $systemInstruction],
        ];

        foreach ($history as $message) {
            $role = $message['role'] ?? '';
            $text = $message['text'] ?? '';

            if (! is_string($text) || $text === '') {
                continue;
            }

            if ($role === 'user') {
                $messages[] = ['role' => 'user', 'content' => $text];
            } elseif ($role === 'assistant') {
                $messages[] = ['role' => 'assistant', 'content' => $text];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $userInput];

        AiAssistantDebug::step('openrouter.tool_start.request', [
            'user_input' => $userInput,
            'history_count' => count($history),
            'tools_count' => count($tools),
            'system_instruction_chars' => strlen($systemInstruction),
        ]);

        $payload = [
            'model' => $this->model(),
            'messages' => $messages,
            'tools' => $this->toOpenAiTools($tools),
            'tool_choice' => 'auto',
        ];

        $body = $this->postChatCompletions($payload, 'tool_start');
        $assistant = $this->extractAssistantMessage($body);
        $messages[] = $assistant;

        $interactionId = (string) Str::uuid();
        $this->conversations->put($interactionId, $messages);

        $result = $this->toToolTurnResult($interactionId, $assistant);

        AiAssistantDebug::step('openrouter.tool_start.response', [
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
        $messages = $this->conversations->get($previousInteractionId);

        if ($messages === null) {
            throw new GeminiInteractionException('OpenRouter conversation thread not found for tool continuation.');
        }

        foreach ($functionResults as $row) {
            /** @var ToolCallData $call */
            $call = $row['call'];
            $result = $row['result'];

            $messages[] = [
                'role' => 'tool',
                'tool_call_id' => $call->id,
                'content' => json_encode($result, JSON_THROW_ON_ERROR),
            ];
        }

        AiAssistantDebug::step('openrouter.tool_continue.request', [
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

        $body = $this->postChatCompletions([
            'model' => $this->model(),
            'messages' => $messages,
            'tools' => $this->toOpenAiTools($tools),
            'tool_choice' => 'auto',
        ], 'tool_continue');

        $assistant = $this->extractAssistantMessage($body);
        $messages[] = $assistant;
        $this->conversations->put($previousInteractionId, $messages);

        $turn = $this->toToolTurnResult($previousInteractionId, $assistant);

        AiAssistantDebug::step('openrouter.tool_continue.response', [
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
     * @param  list<array<string, mixed>>  $geminiStyleTools
     * @return list<array<string, mixed>>
     */
    private function toOpenAiTools(array $geminiStyleTools): array
    {
        $out = [];

        foreach ($geminiStyleTools as $tool) {
            $parameters = $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass];

            if (is_array($parameters) && ($parameters['properties'] ?? null) === []) {
                $parameters['properties'] = new \stdClass;
            }

            $out[] = [
                'type' => 'function',
                'function' => [
                    'name' => (string) ($tool['name'] ?? ''),
                    'description' => (string) ($tool['description'] ?? ''),
                    'parameters' => $parameters,
                ],
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $assistant
     */
    private function toToolTurnResult(string $interactionId, array $assistant): GeminiToolTurnResult
    {
        $functionCalls = [];
        $rawCalls = $assistant['tool_calls'] ?? [];

        if (is_array($rawCalls)) {
            foreach ($rawCalls as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                $id = isset($raw['id']) && is_string($raw['id']) ? $raw['id'] : (string) Str::uuid();
                $fn = $raw['function'] ?? null;

                if (! is_array($fn)) {
                    continue;
                }

                $name = isset($fn['name']) && is_string($fn['name']) ? $fn['name'] : '';
                $argsRaw = $fn['arguments'] ?? '{}';
                $args = [];

                if (is_string($argsRaw) && $argsRaw !== '') {
                    $decoded = json_decode($argsRaw, true);
                    $args = is_array($decoded) ? $decoded : [];
                } elseif (is_array($argsRaw)) {
                    $args = $argsRaw;
                }

                if ($name === '') {
                    continue;
                }

                $functionCalls[] = new ToolCallData($id, $name, $args);
            }
        }

        $text = null;
        $content = $assistant['content'] ?? null;

        if (is_string($content) && trim($content) !== '') {
            $text = $content;
        }

        return new GeminiToolTurnResult(
            interactionId: $interactionId,
            status: $functionCalls === [] ? 'completed' : 'requires_action',
            text: $text,
            functionCalls: $functionCalls,
        );
    }

    private function parseRouteJson(?string $text): CapabilityRouteResult
    {
        if ($text === null || trim($text) === '') {
            throw new GeminiInteractionException('OpenRouter route response contained no output text.');
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new GeminiInteractionException('OpenRouter route output was not valid JSON.');
        }

        $capabilityRaw = $decoded['capability'] ?? null;
        $confidenceRaw = $decoded['confidence'] ?? null;

        if (! is_string($capabilityRaw) || ! is_numeric($confidenceRaw)) {
            throw new GeminiInteractionException('OpenRouter route JSON missing capability or confidence.');
        }

        $capability = CopilotCapability::tryFromRouterValue($capabilityRaw);

        if ($capability === null) {
            throw new GeminiInteractionException('OpenRouter returned an unknown capability.');
        }

        $confidence = (float) $confidenceRaw;

        if ($confidence < 0.0 || $confidence > 1.0) {
            throw new GeminiInteractionException('OpenRouter confidence out of range.');
        }

        return new CapabilityRouteResult($capability, $confidence);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function extractAssistantMessage(array $body): array
    {
        $choices = $body['choices'] ?? null;

        if (! is_array($choices) || $choices === []) {
            throw new GeminiInteractionException('OpenRouter response contained no choices.');
        }

        $message = $choices[0]['message'] ?? null;

        if (! is_array($message)) {
            throw new GeminiInteractionException('OpenRouter response contained no assistant message.');
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractAssistantText(array $body): ?string
    {
        try {
            $message = $this->extractAssistantMessage($body);
        } catch (GeminiInteractionException) {
            return null;
        }

        $content = $message['content'] ?? null;

        return is_string($content) ? $content : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postChatCompletions(array $payload, string $phase): array
    {
        $apiKey = (string) config('ai-assistant.openrouter.api_key', '');
        $baseUrl = rtrim((string) config('ai-assistant.openrouter.base_url'), '/');
        $timeout = (int) config('ai-assistant.openrouter.timeout', 60);

        if ($apiKey === '') {
            throw new GeminiInteractionException('OpenRouter API key is not configured.');
        }

        $started = hrtime(true);
        AiAssistantDebug::step('openrouter.http.start', [
            'phase' => $phase,
            'model' => $payload['model'] ?? null,
            'has_tools' => isset($payload['tools']),
        ]);

        try {
            /** @var Response $response */
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.$apiKey,
                'Content-Type' => 'application/json',
                'HTTP-Referer' => (string) config('ai-assistant.openrouter.http_referer', 'https://theralink.local'),
                'X-Title' => (string) config('ai-assistant.openrouter.app_title', 'TheraLink Copilot'),
            ])
                ->timeout($timeout)
                ->acceptJson()
                ->post($baseUrl.'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            AiAssistantDebug::step('openrouter.http.connection_failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException('OpenRouter request failed to connect.', 0, $e);
        } catch (Throwable $e) {
            AiAssistantDebug::step('openrouter.http.failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException('OpenRouter request failed.', 0, $e);
        }

        $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

        if (! $response->successful()) {
            AiAssistantDebug::step('openrouter.http.error', [
                'phase' => $phase,
                'duration_ms' => $durationMs,
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new GeminiInteractionException(
                sprintf('OpenRouter returned HTTP %d.', $response->status()),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        AiAssistantDebug::step('openrouter.http.ok', [
            'phase' => $phase,
            'duration_ms' => $durationMs,
            'http_status' => $response->status(),
            'id' => $body['id'] ?? null,
        ]);

        return $body;
    }

    private function model(): string
    {
        return (string) config('ai-assistant.openrouter.model');
    }
}
