<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\UpdatePatientSleepPatternData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;

class UpdatePatientSleepPatternAction
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    public function execute(Patient $patient, UpdatePatientSleepPatternData $data): Patient
    {
        return $this->patientService->updateSleepPattern($patient, $data->sleepPattern);
    }
}
