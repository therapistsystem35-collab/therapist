<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\MedicalHistory;

use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Models\MedicalHistory;

class UpdateMedicalHistoryAction
{
    public function __construct(
        private readonly IMedicalHistoryService $medicalHistoryService,
    ) {}

    public function execute(MedicalHistory $medicalHistory, UpdateMedicalHistoryData $data): MedicalHistory
    {
        return $this->medicalHistoryService->update($medicalHistory, $data);
    }
}
