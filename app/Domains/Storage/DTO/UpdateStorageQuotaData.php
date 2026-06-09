<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

readonly class UpdateStorageQuotaData
{
    public function __construct(
        public int $therapistProfileId,
        public int $quotaMb,
    ) {}
}
