<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\LlmUsageData;

/**
 * Maps provider HTTP usage objects onto a normalized token DTO.
 */
final class ParseLlmUsage
{
    /**
     * OpenAI-compatible: Cloudflare Workers AI, OpenRouter.
     *
     * @param  array<string, mixed>  $body
     */
    public static function fromOpenAiCompatible(array $body): LlmUsageData
    {
        $usage = $body['usage'] ?? null;

        if (! is_array($usage)) {
            return LlmUsageData::zero();
        }

        $prompt = self::int($usage['prompt_tokens'] ?? null);
        $completion = self::int($usage['completion_tokens'] ?? null);
        $total = self::int($usage['total_tokens'] ?? null);

        if ($total === 0 && ($prompt > 0 || $completion > 0)) {
            $total = $prompt + $completion;
        }

        return new LlmUsageData($prompt, $completion, $total);
    }

    /**
     * Gemini Interactions API.
     *
     * @param  array<string, mixed>  $body
     */
    public static function fromGemini(array $body): LlmUsageData
    {
        $usage = $body['usage'] ?? null;

        if (! is_array($usage)) {
            return LlmUsageData::zero();
        }

        $prompt = self::int($usage['total_input_tokens'] ?? null);
        $completion = self::int($usage['total_output_tokens'] ?? null);
        $total = self::int($usage['total_tokens'] ?? null);

        if ($total === 0 && ($prompt > 0 || $completion > 0)) {
            $total = $prompt + $completion;
        }

        return new LlmUsageData($prompt, $completion, $total);
    }

    private static function int(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }

        if (is_float($value) || (is_string($value) && is_numeric($value))) {
            return max(0, (int) $value);
        }

        return 0;
    }
}
