<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Short-lived admin library dashboard stats. Mutations must call {@see forget()}.
 */
final class AdminExerciseLibraryStatsCache
{
    public const KEY = 'exercises.admin_library_stats';

    public const IMPORT_BUSY_KEY = 'exercises.admin_library_stats.import_busy';

    public const TTL_SECONDS = 60;

    /**
     * @param  callable(): array{
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     default_library: int,
     *     with_images: int,
     *     without_images: int
     * }  $resolver
     * @return array{
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     default_library: int,
     *     with_images: int,
     *     without_images: int
     * }
     */
    public static function remember(callable $resolver): array
    {
        /** @var array{total: int, active: int, inactive: int, default_library: int, with_images: int, without_images: int} $stats */
        $stats = Cache::remember(self::KEY, self::TTL_SECONDS, static fn (): array => $resolver());

        return $stats;
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    /**
     * During bulk library import, skip per-row invalidation; call {@see endImportBusy()} in batch finally.
     */
    public static function forgetUnlessImportBusy(): void
    {
        if (Cache::get(self::IMPORT_BUSY_KEY) === true) {
            return;
        }

        self::forget();
    }

    public static function beginImportBusy(): void
    {
        Cache::put(self::IMPORT_BUSY_KEY, true, 3600);
    }

    public static function endImportBusy(): void
    {
        Cache::forget(self::IMPORT_BUSY_KEY);
        self::forget();
    }
}
