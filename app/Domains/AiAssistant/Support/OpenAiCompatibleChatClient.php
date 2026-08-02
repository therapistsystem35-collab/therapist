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
use Illuminate\Support\Str;
use Throwable;

/**
 * OpenAI-compatible Chat Completions adapter (OpenRouter, Cloudflare, …).
 */
class OpenAiCompatibleChatClient implements IGeminiInteractionsClient
{
    public function __construct(
        private readonly OpenRouterConversationStore $conversations,
        private readonly string $provider = 'openrouter',
        private readonly ?string $modelOverride = null,
    ) {}

    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        $modeLabel = $data->patientMode ? 'patient' : 'general';
        $page = $this->shortPageLabel($data->pageClass);
        $userContent = "mode={$modeLabel}; page={$page}\n{$data->message}";

        AiAssistantDebug::step($this->provider.'.route.request', [
            'input' => $userContent,
        ]);

        $payload = [
            'model' => $this->model(),
            'messages' => [
                ['role' => 'system', 'content' => ParseCapabilityRoute::systemInstruction()],
                ['role' => 'user', 'content' => $userContent],
            ],
            'temperature' => $this->temperature(0.0),
        ];

        // Cloudflare Workers AI models often reject response_format; prompt already asks for JSON.
        if ($this->provider !== 'cloudflare') {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $body = $this->postChatCompletions($payload, 'route');

        $text = $this->extractAssistantText($body);

        try {
            $route = ParseCapabilityRoute::fromJsonString((string) $text);
            AiAssistantDebug::step($this->provider.'.route.response', [
                'capability' => $route->capability->value,
                'confidence' => $route->confidence,
                'reject_code' => $route->rejectCode?->value,
                'raw_text' => $text,
            ]);

            return $route;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step($this->provider.'.route.parse_failed', [
                'message' => $e->getMessage(),
                'raw_text' => $text,
            ]);

            // Retryable so Cloudflare model / provider failover can try the next option.
            throw $e;
        }
    }

    public function routeToolDomain(string $message): ToolDomainRouteResult
    {
        $userContent = trim($message);

        AiAssistantDebug::step($this->provider.'.domain_route.request', [
            'input' => $userContent,
        ]);

        $payload = [
            'model' => $this->model(),
            'messages' => [
                ['role' => 'system', 'content' => ParseToolDomainRoute::systemInstruction()],
                ['role' => 'user', 'content' => $userContent],
            ],
            'temperature' => $this->temperature(0.0),
        ];

        if ($this->provider !== 'cloudflare') {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $body = $this->postChatCompletions($payload, 'domain_route');
        $text = $this->extractAssistantText($body);

        try {
            $route = ParseToolDomainRoute::fromAssistantText((string) $text);
            AiAssistantDebug::step($this->provider.'.domain_route.response', [
                'domain' => $route->domain->value,
                'confidence' => $route->confidence,
                'raw_text' => $text,
            ]);

            return $route;
        } catch (GeminiInteractionException $e) {
            AiAssistantDebug::step($this->provider.'.domain_route.parse_failed', [
                'message' => $e->getMessage(),
                'raw_text' => $text,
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

        AiAssistantDebug::step($this->provider.'.tool_start.request', [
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
            'temperature' => $this->temperature(0.2),
        ];

        $body = $this->postChatCompletions($payload, 'tool_start');
        $assistant = $this->extractAssistantMessage($body);
        $messages[] = $assistant;

        $interactionId = $this->provider.':'.(string) Str::uuid();
        $this->conversations->put($interactionId, $messages);

        $result = $this->toToolTurnResult($interactionId, $assistant);

        AiAssistantDebug::step($this->provider.'.tool_start.response', [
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
            throw new GeminiInteractionException($this->label().' conversation thread not found for tool continuation.');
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

        AiAssistantDebug::step($this->provider.'.tool_continue.request', [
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

        $continuePayload = [
            'model' => $this->model(),
            'messages' => $messages,
            'temperature' => $this->temperature(0.2),
        ];

        if ($tools !== []) {
            $continuePayload['tools'] = $this->toOpenAiTools($tools);
            $continuePayload['tool_choice'] = 'auto';
        }

        $body = $this->postChatCompletions($continuePayload, 'tool_continue');

        $assistant = $this->extractAssistantMessage($body);
        $messages[] = $assistant;
        $this->conversations->put($previousInteractionId, $messages);

        $turn = $this->toToolTurnResult($previousInteractionId, $assistant);

        AiAssistantDebug::step($this->provider.'.tool_continue.response', [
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

                $functionCalls[] = new ToolCallData($id, ToolNameAlias::resolve($name), $args);
            }
        }

        $text = null;
        $content = $assistant['content'] ?? null;

        if (is_string($content) && trim($content) !== '') {
            $text = $content;
        }

        if ($functionCalls === [] && is_string($text)) {
            $pseudo = ParsePseudoToolCalls::fromAssistantText($text);

            if ($pseudo !== []) {
                $functionCalls = $pseudo;
                $text = ParsePseudoToolCalls::isOnlyToolMarkup($text)
                    ? null
                    : ParsePseudoToolCalls::stripMarkup($text);
            }
        }

        return new GeminiToolTurnResult(
            interactionId: $interactionId,
            status: $functionCalls === [] ? 'completed' : 'requires_action',
            text: $text,
            functionCalls: $functionCalls,
        );
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function extractAssistantMessage(array $body): array
    {
        $choices = $body['choices'] ?? null;

        if (! is_array($choices) || $choices === []) {
            throw new GeminiInteractionException($this->label().' response contained no choices.');
        }

        $message = $choices[0]['message'] ?? null;

        if (! is_array($message)) {
            throw new GeminiInteractionException($this->label().' response contained no assistant message.');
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
        $apiKey = (string) $this->cfg('api_key', '');
        $baseUrl = $this->baseUrl();
        $timeout = (int) $this->cfg('timeout', 60);

        if ($apiKey === '') {
            throw new GeminiInteractionException($this->label().' API key is not configured.');
        }

        if ($baseUrl === '') {
            throw new GeminiInteractionException($this->label().' base URL is not configured.');
        }

        $maxTokens = (int) $this->cfg('max_completion_tokens', 0);
        if ($maxTokens <= 0) {
            $maxTokens = (int) config('ai-assistant.max_completion_tokens', 384);
        }
        if ($maxTokens > 0) {
            $payload['max_completion_tokens'] = $maxTokens;
        }

        // Cloudflare OpenAI-compatible API uses max_tokens (not max_completion_tokens).
        if ($this->provider === 'cloudflare' && $maxTokens > 0) {
            unset($payload['max_completion_tokens']);
            $payload['max_tokens'] = $maxTokens;
        }

        $topP = $this->cfg('top_p', null);
        if ($topP !== null && $topP !== '') {
            $payload['top_p'] = (float) $topP;
        }

        $reasoning = $this->cfg('reasoning_effort', null);
        if (is_string($reasoning) && $reasoning !== '' && $this->provider !== 'cloudflare') {
            $payload['reasoning_effort'] = $reasoning;
        }

        $started = hrtime(true);
        AiAssistantDebug::step($this->provider.'.http.start', [
            'phase' => $phase,
            'model' => $payload['model'] ?? null,
            'has_tools' => isset($payload['tools']),
        ]);

        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
            'Content-Type' => 'application/json',
        ];

        $httpReferer = $this->cfg('http_referer', null);
        if (is_string($httpReferer) && $httpReferer !== '') {
            $headers['HTTP-Referer'] = $httpReferer;
        }

        $appTitle = $this->cfg('app_title', null);
        if (is_string($appTitle) && $appTitle !== '') {
            $headers['X-Title'] = $appTitle;
        }

        try {
            /** @var Response $response */
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->acceptJson()
                ->post($baseUrl.'/chat/completions', $payload);
        } catch (ConnectionException $e) {
            AiAssistantDebug::step($this->provider.'.http.connection_failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException($this->label().' request failed to connect.', null, $e);
        } catch (Throwable $e) {
            AiAssistantDebug::step($this->provider.'.http.failed', [
                'phase' => $phase,
                'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                'class' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw new GeminiInteractionException($this->label().' request failed.', null, $e);
        }

        $durationMs = (int) ((hrtime(true) - $started) / 1_000_000);

        if (! $response->successful()) {
            AiAssistantDebug::step($this->provider.'.http.error', [
                'phase' => $phase,
                'duration_ms' => $durationMs,
                'http_status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new GeminiInteractionException(
                sprintf('%s returned HTTP %d.', $this->label(), $response->status()),
                $response->status(),
            );
        }

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        $usage = ParseLlmUsage::fromOpenAiCompatible($body);
        $accumulator = app(LlmUsageAccumulator::class);
        $accumulator->add($usage);

        AiAssistantDebug::step($this->provider.'.http.ok', [
            'phase' => $phase,
            'duration_ms' => $durationMs,
            'http_status' => $response->status(),
            'id' => $body['id'] ?? null,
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
        if ($this->modelOverride !== null && $this->modelOverride !== '') {
            return $this->modelOverride;
        }

        return (string) $this->cfg('model', '');
    }

    private function baseUrl(): string
    {
        $configured = rtrim((string) $this->cfg('base_url', ''), '/');

        if ($configured !== '') {
            return $configured;
        }

        if ($this->provider === 'cloudflare') {
            $accountId = trim((string) $this->cfg('account_id', ''));

            if ($accountId === '') {
                return '';
            }

            return 'https://api.cloudflare.com/client/v4/accounts/'.$accountId.'/ai/v1';
        }

        return '';
    }

    private function temperature(float $default): float
    {
        $value = $this->cfg('temperature', $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    private function cfg(string $key, mixed $default = null): mixed
    {
        return config('ai-assistant.'.$this->provider.'.'.$key, $default);
    }

    private function label(): string
    {
        return match ($this->provider) {
            'openrouter' => 'OpenRouter',
            'cloudflare' => 'Cloudflare AI',
            default => ucfirst($this->provider),
        };
    }

    private function shortPageLabel(string $pageClass): string
    {
        if ($pageClass === '') {
            return '-';
        }

        $base = class_basename($pageClass);

        return $base !== '' ? $base : '-';
    }
}
