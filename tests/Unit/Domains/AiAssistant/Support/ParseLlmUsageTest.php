<?php

declare(strict_types=1);

use App\Domains\AiAssistant\DTO\LlmUsageData;
use App\Domains\AiAssistant\Support\LlmUsageAccumulator;
use App\Domains\AiAssistant\Support\ParseLlmUsage;

it('parses OpenAI-compatible usage fields', function (): void {
    $usage = ParseLlmUsage::fromOpenAiCompatible([
        'usage' => [
            'prompt_tokens' => 12,
            'completion_tokens' => 34,
            'total_tokens' => 46,
        ],
    ]);

    expect($usage->promptTokens)->toBe(12)
        ->and($usage->completionTokens)->toBe(34)
        ->and($usage->totalTokens)->toBe(46);
});

it('sums prompt and completion when OpenAI total is missing', function (): void {
    $usage = ParseLlmUsage::fromOpenAiCompatible([
        'usage' => [
            'prompt_tokens' => 10,
            'completion_tokens' => 5,
        ],
    ]);

    expect($usage->totalTokens)->toBe(15);
});

it('returns zeros when OpenAI usage is absent', function (): void {
    expect(ParseLlmUsage::fromOpenAiCompatible([]))->toEqual(LlmUsageData::zero());
});

it('parses Gemini Interactions usage fields', function (): void {
    $usage = ParseLlmUsage::fromGemini([
        'usage' => [
            'total_input_tokens' => 7,
            'total_output_tokens' => 20,
            'total_tokens' => 49,
            'total_thought_tokens' => 22,
        ],
    ]);

    expect($usage->promptTokens)->toBe(7)
        ->and($usage->completionTokens)->toBe(20)
        ->and($usage->totalTokens)->toBe(49);
});

it('returns zeros when Gemini usage is absent', function (): void {
    expect(ParseLlmUsage::fromGemini(['id' => 'v1_x']))->toEqual(LlmUsageData::zero());
});

it('accumulates usage across multiple LLM calls', function (): void {
    $acc = new LlmUsageAccumulator;
    $acc->add(new LlmUsageData(10, 2, 12));
    $acc->add(new LlmUsageData(40, 8, 48));

    expect($acc->totals()->promptTokens)->toBe(50)
        ->and($acc->totals()->completionTokens)->toBe(10)
        ->and($acc->totals()->totalTokens)->toBe(60);

    $acc->reset();

    expect($acc->totals())->toEqual(LlmUsageData::zero());
});
