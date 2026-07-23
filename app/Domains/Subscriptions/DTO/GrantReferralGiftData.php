<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

readonly class GrantReferralGiftData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public int $adminUserId,
        public ?string $notes = null,
    ) {}
}
