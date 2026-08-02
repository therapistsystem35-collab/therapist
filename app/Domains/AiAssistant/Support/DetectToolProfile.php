<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Enums\ToolProfile;

/**
 * Rule-first within-domain profile pick. Default: basic.
 */
final class DetectToolProfile
{
    public static function match(string $message, ToolDomain $domain): ToolProfile
    {
        $normalized = mb_strtolower(trim($message));

        if ($normalized === '') {
            return ToolProfile::Basic;
        }

        return match ($domain) {
            ToolDomain::Patients => self::patients($normalized),
            ToolDomain::Appointments => self::appointments($normalized),
            ToolDomain::Sessions => self::sessions($normalized),
            ToolDomain::Exercises => self::exercises($normalized),
            ToolDomain::Statistics => self::statistics($normalized),
            ToolDomain::Account => self::account($normalized),
            default => ToolProfile::Basic,
        };
    }

    private static function patients(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(diagnos(?:e|is|es)|treatment\s*plan|follow[- ]?ups?|case\s*list|demographics|contact|phone|address)\b/u',
            '/\b(appointment\s+history|medical\s+history|case\s+history)\b/u',
            '/\blist\b.+\bcases?\b/u',
            '/\b(what|show|get)\b.+\bcases?\b/u',
            '/\b(more\s+details|case\s+details)\b/u',
            '/\bgetPatient\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
    }

    private static function appointments(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(missed|no[- ]?show|upcoming|next\s+\d+\s+days?)\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
    }

    private static function sessions(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(all\s+sessions|session\s+list|list\s+sessions|history)\b/u',
            '/\bgetPatientSessions\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
    }

    private static function exercises(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(assigned|assignment|hep|home\s*program)\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
    }

    private static function statistics(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(body\s*areas?|common\s+body)\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
    }

    private static function account(string $normalized): ToolProfile
    {
        if (self::matchesAny($normalized, [
            '/\b(template|templates|forms?)\b/u',
        ])) {
            return ToolProfile::Detailed;
        }

        return ToolProfile::Basic;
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
}
