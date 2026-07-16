<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

use Illuminate\Support\Collection;

interface IStorageRepository
{
    public function getUsedBytes(int $therapistProfileId): int;

    /**
     * Denormalized counter on therapist_profiles (not the file_usage ledger).
     */
    public function getRecordedUsedBytes(int $therapistProfileId): int;

    public function getQuotaMb(int $therapistProfileId): int;

    public function getFileCount(int $therapistProfileId): int;

    public function calculateActualUsedBytes(int $therapistProfileId): int;

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void;

    /**
     * Atomically reserve $bytes against therapist_profiles.storage_used_bytes
     * when the result would still be within max_storage (MB).
     *
     * @return bool True when the reservation was applied; false when quota would be exceeded.
     */
    public function tryReserveBytes(int $therapistProfileId, int $bytes): bool;

    /**
     * Release a prior reservation (best-effort decrement; never below zero).
     */
    public function releaseReservedBytes(int $therapistProfileId, int $bytes): void;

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
