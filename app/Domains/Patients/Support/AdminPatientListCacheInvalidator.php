<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use App\Domains\Patients\Services\AdminPatientService;

/**
 * Single source of truth for busting admin patient list/stat caches.
 */
final class AdminPatientListCacheInvalidator
{
    public static function forget(): void
    {
        cache()->forget(AdminPatientService::STATS_CACHE_KEY);
        cache()->forget(AdminPatientService::TOTAL_COUNT_CACHE_KEY);
    }
}
