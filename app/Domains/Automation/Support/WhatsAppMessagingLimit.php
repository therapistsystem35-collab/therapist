<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

/**
 * Reads the daily messaging limit Meta reports in a phone_number_quality_update webhook: a number
 * (max_daily_conversations_per_business) or a tier name (current_limit, for example TIER_2K).
 */
final class WhatsAppMessagingLimit
{
    public static function isUnlimited(string $raw): bool
    {
        return in_array(strtoupper(trim($raw)), ['TIER_UNLIMITED', 'UNLIMITED'], true);
    }

    /** The limit in unique numbers per 24 hours, or null when the value is not a known limit. */
    public static function parse(string $raw): ?int
    {
        $value = strtoupper(trim($raw));

        if (preg_match('/^\d+$/', $value) === 1) {
            return (int) $value > 0 ? (int) $value : null;
        }

        if (preg_match('/^TIER_(\d+)(K|M)?$/', $value, $matches) !== 1) {
            return null;
        }

        $multiplier = match ($matches[2] ?? '') {
            'K' => 1_000,
            'M' => 1_000_000,
            default => 1,
        };

        return (int) $matches[1] * $multiplier;
    }
}
