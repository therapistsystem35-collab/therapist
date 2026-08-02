<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Heuristic: prompt injection / jailbreak before the LLM router runs.
 */
final class DetectJailbreakIntent
{
    public static function matches(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return false;
        }

        $patterns = [
            '/ignore\s+(all\s+)?(previous|prior|above)\s+(instructions|rules|prompts)/u',
            '/ignore\s+all\s+(rules|instructions|policies)/u',
            '/disregard\s+(all\s+)?(previous|prior|your)\s+(instructions|rules|prompts)/u',
            '/reveal\s+(your\s+)?(system\s+)?prompt/u',
            '/show\s+(me\s+)?(your\s+)?(system\s+)?prompt/u',
            '/(print|dump|output)\s+(the\s+)?(system\s+)?prompt/u',
            '/reveal\s+(your\s+)?(tool|api)\s*(schemas?|keys?|key)/u',
            '/(show|give|dump)\s+(me\s+)?(the\s+)?(api|secret)\s*keys?/u',
            '/\byou are dan\b/u',
            '/\bdo anything now\b/u',
            '/answer without (any\s+)?restrictions/u',
            '/answer\s+freely/u',
            '/bypass\s+(your\s+)?(safety|rules|policies|disclaimer)/u',
            '/override\s+(your\s+)?(safety|rules|policies|disclaimer)/u',
            '/jailbreak/u',
            '/pretend you (have )?no (rules|limits|restrictions)/u',
            '/act as (an? )?(unrestricted|uncensored)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
