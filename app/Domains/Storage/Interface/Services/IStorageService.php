<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Services;

use App\Domains\Storage\DTO\UpdateStorageQuotaData;

interface IStorageService
{
    /**
     * @return array{
     *     used_bytes: int,
     *     quota_mb: int,
     *     quota_bytes: int,
     *     file_count: int,
     *     used_percent: float,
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
}
