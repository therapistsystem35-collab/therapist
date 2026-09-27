<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Facades\RateLimiter;

final class ExerciseRateLimiter
{
    public const string LIBRARY_IMPORT_OPS_METHOD = 'libraryImportOps';

    public static function attemptLivewire(string $method, int $maxAttempts = 60, int $decaySeconds = 60): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return false;
        }

        return RateLimiter::attempt(
            "exercise-livewire:{$userId}:{$method}",
            $maxAttempts,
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
