<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;

class UpdatePatientSleepPatternAction
{
    public function __construct(
        private readonly PatientService $patientService,
    ) {}

    public function execute(Patient $patient, ?string $sleepPattern): Patient
    {
        return $this->patientService->updateSleepPattern($patient, $sleepPattern);
    }
}
