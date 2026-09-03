<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

readonly class RemoveQuotaLimitData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public int $quotaLimitId,
    ) {}
}
