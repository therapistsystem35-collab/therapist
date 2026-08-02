<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\LlmUsageData;
use App\Domains\AiAssistant\Enums\CopilotResponseStrategy;

/**
 * Request-scoped sum of LLM token usage across a single chat turn.
 */
final class LlmUsageAccumulator
{
    private LlmUsageData $totals;

    private int $llmCalls = 0;

    private int $toolsLoaded = 0;

    private int $toolSchemaTokens = 0;

    private int $toolResultTokens = 0;

    private ?string $toolDomain = null;

    private ?string $toolProfile = null;

    private CopilotResponseStrategy $responseStrategy = CopilotResponseStrategy::Llm;

    public function __construct()
    {
        $this->totals = LlmUsageData::zero();
    }

    public function reset(): void
    {
        $this->totals = LlmUsageData::zero();
        $this->llmCalls = 0;
        $this->toolsLoaded = 0;
        $this->toolSchemaTokens = 0;
        $this->toolResultTokens = 0;
        $this->toolDomain = null;
        $this->toolProfile = null;
        $this->responseStrategy = CopilotResponseStrategy::Llm;
    }

    public function add(LlmUsageData $usage): void
    {
        $this->totals = $this->totals->add($usage);
        $this->llmCalls++;
    }

    public function totals(): LlmUsageData
    {
        return $this->totals;
    }

    public function llmCalls(): int
    {
        return $this->llmCalls;
    }

    public function setToolDomain(?string $domain): void
    {
        $this->toolDomain = $domain;
    }

    public function toolDomain(): ?string
    {
        return $this->toolDomain;
    }

    public function setToolProfile(?string $profile): void
    {
        $this->toolProfile = $profile;
    }

    public function toolProfile(): ?string
    {
        return $this->toolProfile;
    }

    public function noteToolsLoaded(int $count): void
    {
        $this->toolsLoaded = max($this->toolsLoaded, max(0, $count));
    }

    public function toolsLoaded(): int
    {
        return $this->toolsLoaded;
    }

    public function noteToolSchemaTokens(int $tokens): void
    {
        $this->toolSchemaTokens = max($this->toolSchemaTokens, max(0, $tokens));
    }

    public function toolSchemaTokens(): int
    {
        return $this->toolSchemaTokens;
    }

    public function addToolResultTokens(int $tokens): void
    {
        $this->toolResultTokens += max(0, $tokens);
    }

    public function toolResultTokens(): int
    {
        return $this->toolResultTokens;
    }

    public function setResponseStrategy(CopilotResponseStrategy $strategy): void
    {
        $this->responseStrategy = $strategy;
    }

    public function responseStrategy(): CopilotResponseStrategy
    {
        return $this->responseStrategy;
    }
}
