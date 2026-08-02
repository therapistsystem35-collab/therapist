<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Request-scoped OpenAI-style message threads for multi-step tool calling.
 */
final class OpenRouterConversationStore
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $threads = [];

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    public function put(string $id, array $messages): void
    {
        $this->threads[$id] = $messages;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function get(string $id): ?array
    {
        return $this->threads[$id] ?? null;
    }
}
