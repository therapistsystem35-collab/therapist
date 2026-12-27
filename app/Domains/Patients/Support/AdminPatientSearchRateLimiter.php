<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Per-admin rate limit for Patient Overview search, keyed on the authenticated admin user ID —
 * the same backend primitive {@see ThrottleRequests} uses.
 */
final class AdminPatientSearchRateLimiter
{
    /** Production default; override via config `theralink.rate_limits.admin_patient_search_per_minute`. */
    public const int DEFAULT_MAX_ATTEMPTS = 60;

    public const int DECAY_SECONDS = 60;

    public static function maxAttempts(): int
    {
        return max(1, (int) config(
            'theralink.rate_limits.admin_patient_search_per_minute',
            self::DEFAULT_MAX_ATTEMPTS,
        ));
    }

    public static function attempt(): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return false;
        }

        return RateLimiter::attempt(
            self::key((int) $userId),
            self::maxAttempts(),
            fn (): bool => true,
            self::DECAY_SECONDS,
        );
    }

    public static function clear(int $userId): void
    {
        RateLimiter::clear(self::key($userId));
    }

    private static function key(int $userId): string
    {
        // Shared bucket for list filters + add-modal search.
        return "admin-patient-search:{$userId}";
    }
}
