<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class RecordCopilotTurnLogData
{
    public function __construct(
        public string $chatSessionId,
        public int $therapistId,
        public string $prompt,
        public ?string $response,
        public int $promptTokens,
        public int $responseTokens,
        public int $totalTokens,
        public int $durationMs,
        public ?string $toolDomain = null,
        public int $toolsLoaded = 0,
        public int $llmCalls = 0,
        public ?string $toolProfile = null,
        public int $toolSchemaTokens = 0,
        public int $toolResultTokens = 0,
        public ?string $responseStrategy = null,
    ) {}
}
