<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\SurgicalHistory;

use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;

class CreateSurgicalHistoryAction
{
    public function __construct(
        private readonly ISurgicalHistoryService $surgicalHistoryService,
    ) {}

    public function execute(CreateSurgicalHistoryData $data): SurgicalHistory
    {
        return $this->surgicalHistoryService->create($data);
    }
}
