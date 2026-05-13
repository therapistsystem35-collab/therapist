<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Medication;

use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;

class UpdateMedicationAction
{
    public function __construct(
        private readonly IMedicationService $medicationService,
    ) {}

    public function execute(MedicationHistory $medication, UpdateMedicationData $data): MedicationHistory
    {
        return $this->medicationService->update($medication, $data);
    }
}
