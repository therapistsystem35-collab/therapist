<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\SurgicalHistory;

use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;

class UpdateSurgicalHistoryAction
{
    public function __construct(
        private readonly ISurgicalHistoryService $surgicalHistoryService,
    ) {}

    public function execute(SurgicalHistory $surgicalHistory, UpdateSurgicalHistoryData $data): SurgicalHistory
    {
        return $this->surgicalHistoryService->update($surgicalHistory, $data);
    }
}
