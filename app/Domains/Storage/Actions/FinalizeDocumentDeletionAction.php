<?php

declare(strict_types=1);

namespace App\Domains\Storage\Actions;

use App\Domains\Analytics\Admin\Services\AdminDashboardService;
use App\Domains\Storage\Repositories\FileUsageRepository;
use Illuminate\Support\Facades\DB;

final class FinalizeDocumentDeletionAction
{
    private const string ADMIN_STATS_CACHE_KEY = 'admin:storage:stats';

    private const string ADMIN_THERAPISTS_USAGE_CACHE_KEY = 'admin:storage:therapists_usage';

    public function __construct(
        private readonly FileUsageRepository $fileUsageRepository,
    ) {}

    public function execute(string $sourceType, int $sourceId, ?int $therapistProfileId, int $bytes): void
    {
        $this->fileUsageRepository->deleteForSource($sourceType, $sourceId);

        if ($this->hasValidTherapistProfile($therapistProfileId)) {
            $this->decrementStorageUsed((int) $therapistProfileId, $bytes);
            $this->forgetTherapistCache((int) $therapistProfileId);
        }

        $this->forgetAdminStorageCaches();
    }

    /**
     * @param  list<array{sourceType: string, sourceId: int, therapistProfileId: int|null, bytes: int}>  $rows
     */
    public function executeMany(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $bytesByTherapist = [];
        $touchedTherapists = [];

        foreach ($rows as $row) {
            $this->fileUsageRepository->deleteForSource($row['sourceType'], (int) $row['sourceId']);

            $therapistProfileId = $row['therapistProfileId'];

            if (! $this->hasValidTherapistProfile($therapistProfileId)) {
                continue;
            }

            $therapistProfileId = (int) $therapistProfileId;
            $touchedTherapists[$therapistProfileId] = $therapistProfileId;
            $bytesByTherapist[$therapistProfileId] = ($bytesByTherapist[$therapistProfileId] ?? 0)
                + max(0, (int) $row['bytes']);
        }

        foreach ($bytesByTherapist as $therapistProfileId => $bytes) {
            $this->decrementStorageUsed((int) $therapistProfileId, (int) $bytes);
        }

        foreach ($touchedTherapists as $therapistProfileId) {
            $this->forgetTherapistCache($therapistProfileId);
        }

        $this->forgetAdminStorageCaches();
    }

    private function decrementStorageUsed(int $therapistProfileId, int $bytes): void
    {
        if ($bytes <= 0) {
            return;
        }

        DB::update(
            'UPDATE therapist_profiles
             SET storage_used_bytes = CASE
                 WHEN storage_used_bytes >= ? THEN storage_used_bytes - ?
                 ELSE 0
             END
             WHERE id = ?',
            [$bytes, $bytes, $therapistProfileId],
        );
    }

    private function hasValidTherapistProfile(?int $therapistProfileId): bool
    {
        return $therapistProfileId !== null && $therapistProfileId > 0;
    }

    private function forgetTherapistCache(int $therapistProfileId): void
    {
        cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
    }

    private function forgetAdminStorageCaches(): void
    {
        cache()->forget(self::ADMIN_STATS_CACHE_KEY);
        AdminDashboardService::forgetCaches();
        cache()->forget(self::ADMIN_THERAPISTS_USAGE_CACHE_KEY);
    }
}
