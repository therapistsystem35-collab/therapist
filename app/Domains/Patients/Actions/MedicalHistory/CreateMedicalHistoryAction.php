<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\MedicalHistory;

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\Services\MedicalHistoryService;
use App\Domains\Patients\Models\MedicalHistory;

class CreateMedicalHistoryAction
{
    public function __construct(
        private readonly MedicalHistoryService $medicalHistoryService,
    ) {}

    public function execute(CreateMedicalHistoryData $data): MedicalHistory
    {
        return $this->medicalHistoryService->create($data);
    }
}
