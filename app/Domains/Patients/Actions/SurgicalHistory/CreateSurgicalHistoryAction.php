<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\SurgicalHistory;

use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\Services\SurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;

class CreateSurgicalHistoryAction
{
    public function __construct(
        private readonly SurgicalHistoryService $surgicalHistoryService,
    ) {}

    public function execute(CreateSurgicalHistoryData $data): SurgicalHistory
    {
        return $this->surgicalHistoryService->create($data);
    }
}
