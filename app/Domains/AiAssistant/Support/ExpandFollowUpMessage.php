<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Turns short confirmations ("yes") into an explicit task using the last assistant offer.
 *
 * @phpstan-type HistoryMessage array{role?: mixed, text?: mixed}
 */
final class ExpandFollowUpMessage
{
    /**
     * @param  list<HistoryMessage>  $history
     */
    public static function expand(string $message, array $history): string
    {
        $message = trim($message);

        if ($message === '' || ! self::isAffirmation($message)) {
            return $message;
        }

        $lastAssistant = self::lastAssistantText($history);

        if ($lastAssistant === null || $lastAssistant === '') {
            return $message;
        }

        $offer = self::extractOffer($lastAssistant);

        if ($offer !== null) {
            return 'Yes — please '.$offer;
        }

        // Soft continue: keep last reply tiny so the tool model knows the subject.
        $snippet = mb_strlen($lastAssistant) > 280
            ? mb_substr($lastAssistant, 0, 279).'…'
            : $lastAssistant;

        return "Yes — continue from your last suggestion.\nLast assistant message:\n{$snippet}";
    }

    public static function isAffirmation(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', '', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        if ($normalized === '') {
            return false;
        }

        $exact = [
            'yes', 'y', 'yeah', 'yep', 'yup', 'sure', 'ok', 'okay', 'please',
            'do it', 'go ahead', 'yes please', 'sure please', 'alright', 'right',
            'of course', 'please do', 'yes do it',
        ];

        if (in_array($normalized, $exact, true)) {
            return true;
        }

        return preg_match('/^(yes|yeah|yep|sure|ok|okay|please)\b.{0,24}$/u', $normalized) === 1;
    }

    /**
     * @param  list<HistoryMessage>  $history
     */
    private static function lastAssistantText(array $history): ?string
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $role = $history[$i]['role'] ?? null;
            $text = $history[$i]['text'] ?? null;

            if ($role === 'assistant' && is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }

        return null;
    }

    private static function extractOffer(string $assistantText): ?string
    {
        $patterns = [
            '/would you like(?:\s+me)?\s+to\s+(.+?)(?:\?|$)/iu',
            '/do you want(?:\s+me)?\s+to\s+(.+?)(?:\?|$)/iu',
            '/shall i\s+(.+?)(?:\?|$)/iu',
            '/want me to\s+(.+?)(?:\?|$)/iu',
            '/should i\s+(.+?)(?:\?|$)/iu',
            '/can i\s+(.+?)(?:\?|$)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $assistantText, $matches) !== 1) {
                continue;
            }

            $offer = trim($matches[1] ?? '');
            $offer = rtrim($offer, " \t\n\r\0\x0B.,;");

            if ($offer !== '') {
                return $offer;
            }
        }

        return null;
    }
}
