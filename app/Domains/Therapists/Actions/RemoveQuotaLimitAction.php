<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Interface\Services\ITherapistQuotaLimitService;
use App\Domains\Therapists\Models\QuotaLimit;

final class RemoveQuotaLimitAction
{
    public function __construct(
        private readonly ITherapistQuotaLimitService $quotaLimitService,
    ) {}

    public function execute(RemoveQuotaLimitData $data): QuotaLimit
    {
        return $this->quotaLimitService->removeLimit($data);
    }
}
