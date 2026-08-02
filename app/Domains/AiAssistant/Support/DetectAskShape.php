<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Domain-agnostic classification of what kind of answer the user wants.
 * Used to avoid finalizing mismatched tool results (e.g. a count for a list ask).
 */
final class DetectAskShape
{
    public static function wantsCount(string $message): bool
    {
        $normalized = self::normalize($message);

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/\b(how many|count|total number|number of)\b/u', $normalized) === 1) {
            return true;
        }

        return preg_match('/\bwhat(?:\'s| is) the (?:count|total|number)\b/u', $normalized) === 1;
    }

    public static function wantsList(string $message): bool
    {
        $normalized = self::normalize($message);

        if ($normalized === '' || self::wantsCount($normalized)) {
            return false;
        }

        if (preg_match('/\b(list|list all|show all|mention|enumerate|browse|names?)\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(who are|which .+ (do i|have)|give me (all|every|the list))\b/u', $normalized) === 1) {
            return true;
        }

        return preg_match(
            '/\ball\b.+\b(patients?|appointments?|sessions?|exercises?|cases?)\b/u',
            $normalized,
        ) === 1;
    }

    /**
     * Asks that need a specific entity identity/detail, often via pronouns.
     */
    public static function wantsIdentity(string $message): bool
    {
        $normalized = self::normalize($message);

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/\b(his|her|their|its)\s+name\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\bwho (is|was) (he|she|that|this|it)\b/u', $normalized) === 1) {
            return true;
        }

        return preg_match(
            '/\b(what(?:\'s| is)|tell me)\b.+\b(name|he|she|him|her|they|them|that|this|it)\b/u',
            $normalized,
        ) === 1;
    }

    private static function normalize(string $message): string
    {
        $normalized = mb_strtolower(trim($message));
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return $normalized;
    }
}
