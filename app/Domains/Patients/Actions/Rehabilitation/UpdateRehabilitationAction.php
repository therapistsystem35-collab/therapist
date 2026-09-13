<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Rehabilitation;

use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Services\RehabilitationService;
use App\Domains\Patients\Models\PreviousRehabilation;

class UpdateRehabilitationAction
{
    public function __construct(
        private readonly RehabilitationService $rehabilitationService,
    ) {}

    public function execute(PreviousRehabilation $rehab, UpdateRehabilitationData $data): PreviousRehabilation
    {
        return $this->rehabilitationService->update($rehab, $data);
    }
}
