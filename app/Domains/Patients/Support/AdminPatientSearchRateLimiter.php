<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Livewire equivalent of the admin JSON route convention {@see routes/web.php}
 * `->middleware('throttle:60,1')` used by {@see \App\Http\Controllers\Admin\ExerciseLibraryJsonController}.
 *
 * Patient Overview search has no dedicated admin-api route, so route middleware cannot
 * be applied per search action without a larger refactor. This helper applies the same
 * limit (60 attempts per 60 seconds) keyed on the authenticated admin user ID — the
 * same backend primitive {@see \Illuminate\Routing\Middleware\ThrottleRequests} uses.
 */
final class AdminPatientSearchRateLimiter
{
    /** Matches `throttle:60,1` on admin-api exercise JSON routes. */
    public const int MAX_ATTEMPTS = 60;

    public const int DECAY_SECONDS = 60;

    public static function attempt(): bool
    {
        $userId = auth()->id();

        if ($userId === null) {
            return false;
        }

        return RateLimiter::attempt(
            self::key((int) $userId),
            self::MAX_ATTEMPTS,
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
        // Shared bucket for list filters + add-modal search, mirroring how
        // throttle:60,1 shares one per-user bucket across admin-api routes.
        return "admin-patient-search:{$userId}";
    }
}
