<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Medication;

use App\Domains\Patients\Services\MedicationService;
use App\Domains\Patients\Models\MedicationHistory;

class DeleteMedicationAction
{
    public function __construct(
        private readonly MedicationService $medicationService,
    ) {}

    public function execute(MedicationHistory $medication): void
    {
        $this->medicationService->delete($medication);
    }
}
