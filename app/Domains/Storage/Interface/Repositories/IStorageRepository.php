<?php

declare(strict_types=1);

namespace App\Domains\Storage\Interface\Repositories;

interface IStorageRepository
{
    public function getUsedBytes(int $therapistProfileId): int;

    public function getQuotaMb(int $therapistProfileId): int;

    public function getFileCount(int $therapistProfileId): int;

    public function calculateActualUsedBytes(int $therapistProfileId): int;

    public function updateQuotaMb(int $therapistProfileId, int $quotaMb): void;
}
