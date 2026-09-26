<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\DTO\ParsedPlanDurationToken;

/**
 * Parses Admin plan-modal duration tokens: plain months, `d:{days}`, `c:{months}`.
 */
final class PlanDurationTokenParser
{
    public static function parse(string $rawDuration): ParsedPlanDurationToken
    {
        $rawDuration = trim($rawDuration);

        if (str_starts_with($rawDuration, 'd:')) {
            return new ParsedPlanDurationToken(
                durationMonths: null,
                durationDays: (int) substr($rawDuration, 2),
                customDurationMonths: null,
            );
        }

        if (str_starts_with($rawDuration, 'c:')) {
            return new ParsedPlanDurationToken(
                durationMonths: null,
                durationDays: null,
                customDurationMonths: (int) substr($rawDuration, 2),
            );
        }

        if ($rawDuration !== '') {
            return new ParsedPlanDurationToken(
                durationMonths: (int) $rawDuration,
                durationDays: null,
                customDurationMonths: null,
            );
        }

        return new ParsedPlanDurationToken(
            durationMonths: null,
            durationDays: null,
            customDurationMonths: null,
        );
    }
}
