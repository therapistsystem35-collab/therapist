<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Medication;

use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;

class CreateMedicationAction
{
    public function __construct(
        private readonly IMedicationService $medicationService,
    ) {}

    public function execute(CreateMedicationData $data): MedicationHistory
    {
        return $this->medicationService->create($data);
    }
}
