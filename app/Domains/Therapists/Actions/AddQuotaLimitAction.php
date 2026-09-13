<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\Services\TherapistQuotaLimitService;
use App\Domains\Therapists\Models\QuotaLimit;

final class AddQuotaLimitAction
{
    public function __construct(
        private readonly TherapistQuotaLimitService $quotaLimitService,
    ) {}

    public function execute(AddQuotaLimitData $data): QuotaLimit
    {
        return $this->quotaLimitService->addLimit($data);
    }
}
