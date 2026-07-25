<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;

class UpdatePatientProfileDetailsAction
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    public function execute(
        Patient $patient,
        UpdatePatientProfileDetailsData $data,
        bool $skipUserIdentity = false,
    ): Patient {
        return $this->patientService->updateProfileDetails($patient, $data, $skipUserIdentity);
    }

    /**
     * Persist only the given patient-table attributes (section save).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function executeAttributes(Patient $patient, array $attributes): Patient
    {
        return $this->patientService->updateProfileAttributes($patient, $attributes);
    }
}
