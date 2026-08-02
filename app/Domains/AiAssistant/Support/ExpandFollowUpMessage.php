<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Turns short confirmations and referential follow-ups into explicit prompts
 * using prior chat turns (domain-agnostic — any entity, not only patients).
 *
 * @phpstan-type HistoryMessage array{role?: mixed, text?: mixed}
 */
final class ExpandFollowUpMessage
{
    private const MAX_REFERENTIAL_CHARS = 160;

    private const SNIPPET_CHARS = 280;

    /**
     * @param  list<HistoryMessage>  $history
     */
    public static function expand(string $message, array $history): string
    {
        $message = trim($message);

        if ($message === '') {
            return $message;
        }

        if (self::isAffirmation($message)) {
            return self::expandAffirmation($message, $history);
        }

        if (self::isReferential($message)) {
            return self::expandReferential($message, $history);
        }

        return $message;
    }

    /**
     * Subject for tool-domain / profile rules. Never use the expanded context blob —
     * injected history words (e.g. "Body Area", "how many cases") poison routing.
     *
     * @param  list<HistoryMessage>  $history
     */
    public static function routingSubject(string $originalMessage, array $history): string
    {
        $original = trim($originalMessage);

        if ($original === '') {
            return $original;
        }

        if (self::isAffirmation($original)) {
            return self::lastRoleText($history, 'user') ?? $original;
        }

        return $original;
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
     * Short follow-ups that depend on prior turns (pronouns / deixis).
     */
    public static function isReferential(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        if ($normalized === '' || mb_strlen($normalized) > self::MAX_REFERENTIAL_CHARS) {
            return false;
        }

        if (self::isAffirmation($normalized)) {
            return false;
        }

        if (preg_match('/\b(he|she|him|her|his|hers|they|them|their)\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match(
            '/\b(this|that|those|these)\s+(one|patient|person|appointment|session|case|exercise|file)\b/u',
            $normalized,
        ) === 1) {
            return true;
        }

        if (preg_match('/\b(the name|which one|same one|from (above|before|earlier))\b/u', $normalized) === 1) {
            return true;
        }

        return preg_match('/\b(it|its)\b/u', $normalized) === 1
            && mb_strlen($normalized) <= 60;
    }

    /**
     * @param  list<HistoryMessage>  $history
     */
    private static function expandAffirmation(string $message, array $history): string
    {
        $lastAssistant = self::lastRoleText($history, 'assistant');

        if ($lastAssistant === null || $lastAssistant === '') {
            return $message;
        }

        $offer = self::extractOffer($lastAssistant);

        if ($offer !== null) {
            return 'Yes — please '.$offer;
        }

        $snippet = self::snippet($lastAssistant);

        return "Yes — continue from your last suggestion.\nLast assistant message:\n{$snippet}";
    }

    /**
     * @param  list<HistoryMessage>  $history
     */
    private static function expandReferential(string $message, array $history): string
    {
        $lastUser = self::lastRoleText($history, 'user');
        $lastAssistant = self::lastRoleText($history, 'assistant');

        if ($lastUser === null && $lastAssistant === null) {
            return $message;
        }

        $parts = [
            'Current question: '.$message,
            '',
            'Context from earlier in this chat:',
        ];

        if ($lastUser !== null) {
            $parts[] = 'User: '.self::snippet($lastUser);
        }

        if ($lastAssistant !== null) {
            $parts[] = 'Assistant: '.self::snippet($lastAssistant);
        }

        $parts[] = '';
        $parts[] = 'Resolve pronouns and references using that context. Answer the current question.';

        return implode("\n", $parts);
    }

    /**
     * @param  list<HistoryMessage>  $history
     */
    private static function lastRoleText(array $history, string $role): ?string
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            $rowRole = $history[$i]['role'] ?? null;
            $text = $history[$i]['text'] ?? null;

            if ($rowRole === $role && is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }

        return null;
    }

    private static function snippet(string $text): string
    {
        if (mb_strlen($text) <= self::SNIPPET_CHARS) {
            return $text;
        }

        return mb_substr($text, 0, self::SNIPPET_CHARS - 1).'…';
    }

    private static function extractOffer(string $assistantText): ?string
    {
        $patterns = [
            '/would you like(?:\s+me)?\s+to\s+(.+?)(?:\?|$)/iu',
            '/would you like\s+(.+?)(?:\?|$)/iu',
            '/do you want(?:\s+me)?\s+to\s+(.+?)(?:\?|$)/iu',
            '/do you want\s+(.+?)(?:\?|$)/iu',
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
