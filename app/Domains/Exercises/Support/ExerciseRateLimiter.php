<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Facades\RateLimiter;

final class ExerciseRateLimiter
{
    public const string LIBRARY_IMPORT_OPS_METHOD = 'libraryImportOps';

    /**
     * Apply optional testing/prod cap from `theralink.rate_limits.livewire_per_minute_cap`.
     */
    public static function resolveMaxAttempts(int $requested): int
    {
        $cap = config('theralink.rate_limits.livewire_per_minute_cap');

        if ($cap === null || $cap === '') {
            return max(1, $requested);
        }

        return max(1, min($requested, (int) $cap));
    }

    public static function attemptLivewire(string $method, int $maxAttempts = 60, int $decaySeconds = 60): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return false;
        }

        return RateLimiter::attempt(
            "exercise-livewire:{$userId}:{$method}",
            self::resolveMaxAttempts($maxAttempts),
            fn (): bool => true,
            $decaySeconds,
        );
    }

    /**
     * Shared anti-spam window for admin library import / range / backfill Livewire entry points.
     */
    public static function attemptLibraryImportOps(int $maxAttempts = 1, int $decaySeconds = 60): bool
    {
        return self::attemptLivewire(self::LIBRARY_IMPORT_OPS_METHOD, $maxAttempts, $decaySeconds);
    }

    public static function clearLivewire(int $userId, string $method): void
    {
        RateLimiter::clear("exercise-livewire:{$userId}:{$method}");
    }
}
