<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\DTO\ToolDomainRouteResult;
use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolDomainRouteSource;

/**
 * Rule-first tool-domain routing (no LLM). High confidence skips LLM domain router.
 */
final class DetectToolDomain
{
    private const float HIGH_CONFIDENCE = 0.92;

    public static function match(string $message): ?ToolDomainRouteResult
    {
        $message = trim($message);

        if ($message === '') {
            return null;
        }

        $normalized = mb_strtolower($message);

        // File numbers / explicit patient file → patients
        if (preg_match('/\bP-\d{2,}\b/ui', $message) === 1
            || preg_match('/\bfile[\s_-]*(no|nb|number|#|num)\b/ui', $normalized) === 1) {
            return self::hit(ToolDomain::Patients);
        }

        if (self::matchesAny($normalized, [
            '/\b(appointment|appointments|schedule|calendar|missed|upcoming)\b/u',
            '/\btoday\'?s?\b.+\b(appointment|appointments|schedule)\b/u',
            '/\b(appointment|appointments)\b.+\b(today|tomorrow|week|month)\b/u',
        ])) {
            return self::hit(ToolDomain::Appointments);
        }

        if (self::matchesAny($normalized, [
            '/\b(session|sessions|workout|note|notes)\b/u',
            '/\blast\s+session\b/u',
        ]) && ! self::matchesAny($normalized, ['/\bexercise\b/u'])) {
            return self::hit(ToolDomain::Sessions);
        }

        if (self::matchesAny($normalized, [
            '/\b(exercise|exercises|hep|home\s*program)\b/u',
        ])) {
            return self::hit(ToolDomain::Exercises);
        }

        if (self::matchesAny($normalized, [
            '/\b(attendance|practice\s*stats?|statistics|overview)\b/u',
            '/\b(body\s*areas|common\s+body\s*areas?|by\s+body\s*area)\b/u',
            '/\b(how many|count|total)\b.+\b(cases?)\b/u',
        ])) {
            return self::hit(ToolDomain::Statistics);
        }

        if (self::matchesAny($normalized, [
            '/\b(progress\s*summary|report|reports)\b/u',
        ])) {
            return self::hit(ToolDomain::Reports);
        }

        if (self::matchesAny($normalized, [
            '/\b(subscription|plan|billing|income|revenue|template|templates|forms?)\b/u',
        ])) {
            return self::hit(ToolDomain::Account);
        }

        if (self::matchesAny($normalized, [
            '/\b(patient|patients|diagnos(?:e|is|es)|treatment\s*plan|cases?|case\s*list|follow[- ]?ups?)\b/u',
            '/\b(how many|count|total)\b.+\bpatients?\b/u',
            '/\b(get|show|find|search|lookup|look up)\b.+\bpatient\b/u',
            '/\b(more\s+details|case\s+details|details\s+on\s+this\s+case)\b/u',
        ])) {
            return self::hit(ToolDomain::Patients);
        }

        if (self::matchesAny($normalized, [
            '/\b(how many|count|total)\b.+\bappointments?\b/u',
        ])) {
            return self::hit(ToolDomain::Appointments);
        }

        return null;
    }

    /**
     * @param  list<string>  $patterns
     */
    private static function matchesAny(string $normalized, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function hit(ToolDomain $domain): ToolDomainRouteResult
    {
        return new ToolDomainRouteResult(
            domain: $domain,
            confidence: self::HIGH_CONFIDENCE,
            source: ToolDomainRouteSource::Rules,
        );
    }
}
