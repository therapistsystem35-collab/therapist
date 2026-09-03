<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Services;

use App\Domains\Therapists\DTO\AddQuotaLimitData;
use App\Domains\Therapists\DTO\RemoveQuotaLimitData;
use App\Domains\Therapists\Models\QuotaLimit;

interface ITherapistQuotaLimitService
{
    public function addLimit(AddQuotaLimitData $data): QuotaLimit;

    public function removeLimit(RemoveQuotaLimitData $data): QuotaLimit;
}
