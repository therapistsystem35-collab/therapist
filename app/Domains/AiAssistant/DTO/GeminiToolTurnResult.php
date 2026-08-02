<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

/**
 * One Gemini Interactions response during a Database tool loop.
 */
final readonly class GeminiToolTurnResult
{
    /**
     * @param  list<ToolCallData>  $functionCalls
     */
    public function __construct(
        public string $interactionId,
        public string $status,
        public ?string $text,
        public array $functionCalls,
    ) {}

    public function hasFunctionCalls(): bool
    {
        return $this->functionCalls !== [];
    }
}
