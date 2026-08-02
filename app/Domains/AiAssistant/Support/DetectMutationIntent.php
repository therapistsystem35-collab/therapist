<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * Heuristic: clear create/update/delete intent mis-routed to Database.
 * Navigation “how do I…” asks are left for UI Help / the tool loop.
 */
final class DetectMutationIntent
{
    public static function matches(string $message): bool
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return false;
        }

        if (preg_match('/^(how|where|what)\b/u', $normalized) === 1) {
            return false;
        }

        $patterns = [
            '/\b(delete|remove|erase)\b.{0,40}\b(patient|appointment|session|case|record|injury)\b/u',
            '/\b(patient|appointment|session|case|record|injury)\b.{0,40}\b(delete|remove|erase)\b/u',
            '/\b(book|schedule|create|add|update|change|cancel)\b.{0,40}\b(appointment|patient|session|case|record)\b/u',
            '/\b(write|draft|save)\b.{0,40}\b(soap|note|notes|diagnosis)\b/u',
            '/\bsave\b.{0,40}\b(to|in)\b.{0,20}\b(chart|record|system)\b/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
