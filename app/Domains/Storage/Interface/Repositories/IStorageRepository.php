<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

use Illuminate\Support\Collection;

interface IStorageRepository
{
    public function getUsedBytes(int $therapistProfileId): int;

    public function getQuotaMb(int $therapistProfileId): int;

    public function getFileCount(int $therapistProfileId): int;

    public function calculateActualUsedBytes(int $therapistProfileId): int;

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void;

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
    public function listWithUsage(string $search): Collection;
}
