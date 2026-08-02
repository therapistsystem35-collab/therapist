<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-therapist Copilot send quota (Phase E). Reject turns share this bucket.
 */
final class AiAssistantRateLimiter
{
    public static function attempt(int $therapistId): bool
    {
        $max = (int) config('ai-assistant.rate_limit_per_minute', 40);

        if ($max <= 0) {
            return true;
        }

        return RateLimiter::attempt(
            self::key($therapistId),
            $max,
            static fn (): bool => true,
            60,
        );
    }

    public static function clear(int $therapistId): void
    {
        RateLimiter::clear(self::key($therapistId));
    }

    public static function key(int $therapistId): string
    {
        return "ai-assistant:send:{$therapistId}";
    }
}
