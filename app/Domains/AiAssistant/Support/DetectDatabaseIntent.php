<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

/**
 * High-confidence practice-data intents — skip the LLM router (saves tokens, avoids bad JSON).
 */
final class DetectDatabaseIntent
{
    public static function matches(string $message): bool
    {
        $message = trim($message);

        if ($message === '' || DetectMutationIntent::matches($message)) {
            return false;
        }

        // Explicit patient file numbers (e.g. P-0001).
        if (preg_match('/\bP-\d{2,}\b/ui', $message) === 1) {
            return true;
        }

        if (preg_match('/\bfile[\s_-]*(no|nb|number|#|num)\b/ui', $message) === 1) {
            return true;
        }

        $normalized = mb_strtolower($message);

        if (preg_match('/\b(how many|count|total)\b.+\b(patients?|appointments?|sessions?|cases?)\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(get|show|find|search|lookup|look up)\b.+\b(patient|appointment|session|case|diagnosis)\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(patient|appointment|session)\b.+\b(info|information|details|summary|diagnosis|diagnose|schedule)\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(diagnos(?:e|is|es))\b/u', $normalized) === 1) {
            return true;
        }

        if (preg_match('/\b(today\'?s?|upcoming|missed)\b.+\bappointments?\b/u', $normalized) === 1) {
            return true;
        }

        return false;
    }
}
