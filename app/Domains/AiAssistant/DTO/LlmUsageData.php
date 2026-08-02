<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class LlmUsageData
{
    public function __construct(
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
    ) {}

    public static function zero(): self
    {
        return new self(0, 0, 0);
    }

    public function add(self $other): self
    {
        return new self(
            promptTokens: $this->promptTokens + $other->promptTokens,
            completionTokens: $this->completionTokens + $other->completionTokens,
            totalTokens: $this->totalTokens + $other->totalTokens,
        );
    }
}
