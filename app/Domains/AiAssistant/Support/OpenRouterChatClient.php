<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * OpenRouter Chat Completions adapter.
 */
final class OpenRouterChatClient extends OpenAiCompatibleChatClient
{
    public function __construct(OpenRouterConversationStore $conversations)
    {
        parent::__construct($conversations, 'openrouter');
    }
}
