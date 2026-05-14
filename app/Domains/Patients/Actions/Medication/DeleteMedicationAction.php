<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Medication;

use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;

class DeleteMedicationAction
{
    public function __construct(
        private readonly IMedicationService $medicationService,
    ) {}

    public function execute(MedicationHistory $medication): void
    {
        $this->medicationService->delete($medication);
    }
}
