<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Short greetings / thanks / bye — answer with a template, never call the LLM router.
 */
final class DetectGreetingIntent
{
    public static function matches(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        if ($normalized === '') {
            return true;
        }

        $patterns = [
            '/^(hi|hello|hey|howdy|yo|hiya)( there| everyone| team)?$/u',
            '/^good (morning|afternoon|evening|day)$/u',
            '/^(thanks|thank you|thx|ty)( so much| a lot)?$/u',
            '/^(ok|okay|cool|great|nice|sure|alright)$/u',
            '/^(bye|goodbye|see you|cya|later)$/u',
            '/^how (are|r) (you|u)( doing| today)?$/u',
            '/^(hi|hello|hey)\b.{0,24}$/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function reply(string $message): string
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        if (preg_match('/^(thanks|thank you|thx|ty)\b/u', $normalized) === 1) {
            return 'You’re welcome.';
        }

        if (preg_match('/^(bye|goodbye|see you|cya|later)$/u', $normalized) === 1) {
            return 'Bye!';
        }

        return 'Hi! Ask about patients, appointments, or sessions.';
    }
}
