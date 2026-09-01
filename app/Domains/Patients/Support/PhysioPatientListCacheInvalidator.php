<?php

declare(strict_types=1);

namespace App\Domains\Patients\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Busts physio Patients list caseload / filtered COUNT caches for a therapist.
 *
 * Uses a per-therapist version counter so all filter-hash entries invalidate
 * without scanning Redis. Individual count entries still expire via TTL.
 */
final class PhysioPatientListCacheInvalidator
{
    public static function versionKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:physio_patient_list_count_version";
    }

    public static function filteredCountKey(int $therapistUserId, int $version, string $filterFingerprint): string
    {
        return "therapist:{$therapistUserId}:patient_filtered_count:v{$version}:{$filterFingerprint}";
    }

    public static function currentVersion(int $therapistUserId): int
    {
        return (int) Cache::get(self::versionKey($therapistUserId), 1);
    }

    public static function forgetForTherapist(int $therapistUserId): void
    {
        $versionKey = self::versionKey($therapistUserId);

        if (Cache::has($versionKey)) {
            Cache::increment($versionKey);

            return;
        }

        Cache::forever($versionKey, 2);
    }
}
