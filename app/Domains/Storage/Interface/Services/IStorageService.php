<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Services;

use App\Domains\Storage\DTO\UpdateStorageQuotaData;
use Illuminate\Support\Collection;

interface IStorageService
{
    /**
     * @return array{
     *     used_bytes: int,
     *     quota_mb: int,
     *     quota_bytes: int,
     *     file_count: int,
     *     used_percent: float,
     *     usage_label: string,
     *     quota_label: string,
     *     used_label: string,
     *     status: string,
     *     remaining_label: string,
     * }
     */
    public function getStats(int $therapistProfileId): array;

    public function updateQuota(UpdateStorageQuotaData $data): void;

    public function usedPercent(int $therapistProfileId): float;

    public function usedLabel(int $therapistProfileId): string;

    public function status(int $therapistProfileId): string;

    /**
     * @return array{
     *     total_used_bytes: int,
     *     at_limit_count: int,
     *     near_limit_count: int,
     *     total_therapists: int,
     * }
     */
    public function getSystemStats(): array;

    /**
     * @return Collection<int, object>
     */
    public function listTherapistsWithUsage(string $search): Collection;

    public function getFileCount(int $therapistProfileId): int;

    public function notifyAfterUpload(int $therapistProfileId, string $previousStatus, float $previousPercent): void;
}
