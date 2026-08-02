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
 * Tries LLM providers in order (e.g. OpenRouter → Gemini) on retryable failures.
 */
final class FailoverLlmClient implements IGeminiInteractionsClient
{
    /**
     * @param  array<string, IGeminiInteractionsClient>  $clients  Ordered map of provider name => client
     * @param  array<string, string>  $interactionOwner  interactionId => provider name
     */
    public function __construct(
        private readonly array $clients,
        private array $interactionOwner = [],
    ) {}

    public function routeCapability(CopilotMessageData $data): CapabilityRouteResult
    {
        return $this->attempt('route', static fn (IGeminiInteractionsClient $client): CapabilityRouteResult => $client->routeCapability($data));
    }

    public function routeToolDomain(string $message): ToolDomainRouteResult
    {
        return $this->attempt(
            'domain_route',
            static fn (IGeminiInteractionsClient $client): ToolDomainRouteResult => $client->routeToolDomain($message),
        );
    }

    public function startToolTurn(
        string $systemInstruction,
        string $userInput,
        array $tools,
        array $history = [],
    ): GeminiToolTurnResult {
        return $this->attempt(
            'tool_start',
            function (IGeminiInteractionsClient $client, string $name) use ($systemInstruction, $userInput, $tools, $history): GeminiToolTurnResult {
                $result = $client->startToolTurn($systemInstruction, $userInput, $tools, $history);
                $this->interactionOwner[$result->interactionId] = $name;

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
        $owner = $this->interactionOwner[$previousInteractionId] ?? $this->guessOwner($previousInteractionId);
        $client = $this->clients[$owner] ?? null;

        if ($client === null) {
            throw new GeminiInteractionException('No LLM provider owns this tool conversation.');
        }

        AiAssistantDebug::step('llm.failover.continue', [
            'provider' => $owner,
            'previous_interaction_id' => $previousInteractionId,
        ]);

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
     * @param  callable(IGeminiInteractionsClient, string): T  $callback
     * @return T
     */
    private function attempt(string $operation, callable $callback): mixed
    {
        if ($this->clients === []) {
            throw new GeminiInteractionException('No LLM providers are configured for failover.');
        }

        $last = null;
        $tried = 0;
        $maxProviders = max(1, (int) config('ai-assistant.failover_max_providers', 2));

        foreach ($this->clients as $name => $client) {
            if ($tried >= $maxProviders) {
                break;
            }

            $tried++;

            AiAssistantDebug::step('llm.failover.try', [
                'provider' => $name,
                'operation' => $operation,
                'attempt' => $tried,
                'max_providers' => $maxProviders,
            ]);

            try {
                $result = $callback($client, $name);

                AiAssistantDebug::step('llm.failover.ok', [
                    'provider' => $name,
                    'operation' => $operation,
                ]);

                return $result;
            } catch (GeminiInteractionException $e) {
                $last = $e;

                AiAssistantDebug::step('llm.failover.skip', [
                    'provider' => $name,
                    'operation' => $operation,
                    'retryable' => $e->isRetryable(),
                    'http_status' => $e->httpStatus(),
                    'message' => $e->getMessage(),
                ]);

                if (! $e->isRetryable()) {
                    throw $e;
                }
            }
        }

        throw $last ?? new GeminiInteractionException('All LLM providers failed.');
    }

    private function guessOwner(string $interactionId): string
    {
        if (str_starts_with($interactionId, 'openrouter:')) {
            return 'openrouter';
        }

        if (str_starts_with($interactionId, 'cloudflare:')) {
            return 'cloudflare';
        }

        if (str_starts_with($interactionId, 'gemini:')) {
            return 'gemini';
        }

        return array_key_first($this->clients) ?? 'openrouter';
    }
}
