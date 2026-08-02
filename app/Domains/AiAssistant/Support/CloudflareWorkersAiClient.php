<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\CapabilityRouteResult;
use App\Domains\AiAssistant\DTO\CopilotMessageData;
use App\Domains\AiAssistant\DTO\GeminiToolTurnResult;
use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;
use App\Domains\AiAssistant\Exceptions\GeminiInteractionException;
use App\Domains\AiAssistant\Interface\Services\IGeminiInteractionsClient;

/**
 * Cloudflare Workers AI (OpenAI-compatible) with in-provider model failover.
 */
final class CloudflareWorkersAiClient implements IGeminiInteractionsClient
{
    /** @var array<string, string> interactionId => model */
    private array $interactionModels = [];

    public function __construct(
        private readonly OpenRouterConversationStore $conversations,
    ) {}

    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        return $this->attemptModels(
            'route',
            static fn (OpenAiCompatibleChatClient $client): CapabilityRouteResult => $client->routeCapability($data),
        );
    }

    public function routeToolDomain(string $message): ToolDomainRouteResult
    {
        return $this->attemptModels(
            'domain_route',
            static fn (OpenAiCompatibleChatClient $client): ToolDomainRouteResult => $client->routeToolDomain($message),
        );
    }

    public function startToolTurn(
        string $systemInstruction,
        string $userInput,
        array $tools,
        array $history = [],
    ): GeminiToolTurnResult {
        return $this->attemptModels(
            'tool_start',
            function (OpenAiCompatibleChatClient $client, string $model) use ($systemInstruction, $userInput, $tools, $history): GeminiToolTurnResult {
                $result = $client->startToolTurn($systemInstruction, $userInput, $tools, $history);
                $this->interactionModels[$result->interactionId] = $model;

                return $result;
            },
        );
    }

    public function continueWithToolResults(
        string $previousInteractionId,
        array $functionResults,
        array $tools,
        string $systemInstruction,
    ): GeminiToolTurnResult {
        $model = $this->interactionModels[$previousInteractionId]
            ?? (string) config('ai-assistant.cloudflare.model', '');

        $client = new OpenAiCompatibleChatClient($this->conversations, 'cloudflare', $model !== '' ? $model : null);

        return $client->continueWithToolResults(
            $previousInteractionId,
            $functionResults,
            $tools,
            $systemInstruction,
        );
    }

    /**
     * @template T
     *
     * @param  callable(OpenAiCompatibleChatClient, string): T  $callback
     * @return T
     */
    private function attemptModels(string $operation, callable $callback): mixed
    {
        $models = $this->models();

        if ($models === []) {
            throw new GeminiInteractionException('Cloudflare AI model is not configured.');
        }

        $last = null;

        foreach ($models as $model) {
            AiAssistantDebug::step('llm.failover.try', [
                'provider' => 'cloudflare',
                'operation' => $operation,
                'model' => $model,
            ]);

            try {
                $client = new OpenAiCompatibleChatClient($this->conversations, 'cloudflare', $model);
                $result = $callback($client, $model);

                AiAssistantDebug::step('llm.failover.ok', [
                    'provider' => 'cloudflare',
                    'operation' => $operation,
                    'model' => $model,
                ]);

                return $result;
            } catch (GeminiInteractionException $e) {
                $last = $e;

                AiAssistantDebug::step('llm.failover.skip', [
                    'provider' => 'cloudflare',
                    'operation' => $operation,
                    'model' => $model,
                    'retryable' => $e->isRetryable(),
                    'http_status' => $e->httpStatus(),
                    'message' => $e->getMessage(),
                ]);

                if (! $e->isRetryable()) {
                    throw $e;
                }
            }
        }

        throw $last ?? new GeminiInteractionException('All Cloudflare AI models failed.');
    }

    /**
     * @return list<string>
     */
    private function models(): array
    {
        /** @var mixed $configured */
        $configured = config('ai-assistant.cloudflare.models', []);
        $models = [];

        if (is_array($configured)) {
            foreach ($configured as $model) {
                if (is_string($model) && trim($model) !== '') {
                    $models[] = trim($model);
                }
            }
        }

        $primary = trim((string) config('ai-assistant.cloudflare.model', ''));

        if ($primary !== '') {
            array_unshift($models, $primary);
        }

        return array_values(array_unique($models));
    }
}
