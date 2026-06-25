<?php

declare(strict_types=1);

namespace App\Domains\Therapists\DTO;

use App\Domains\Therapists\Enums\QuotaLimitType;

readonly class AddQuotaLimitData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public QuotaLimitType $type,
        public int $nb,
        public ?string $note = null,
    ) {}
}
