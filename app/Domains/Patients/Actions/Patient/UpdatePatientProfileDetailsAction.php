<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Users\Support\NameCasing;

class UpdatePatientProfileDetailsAction
{
    public function __construct(
        private readonly PatientService $patientService,
    ) {}

    /**
     * Persist only the given patient-table attributes (section save).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function executeAttributes(Patient $patient, array $attributes): Patient
    {
        foreach (['mother_name', 'father_name', 'reffered_by', 'emergency_contact_name', 'insurance_holder_name'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = is_string($attributes[$field]) || $attributes[$field] === null
                    ? NameCasing::format($attributes[$field])
                    : $attributes[$field];
            }
        }

        return $this->patientService->updateProfileAttributes($patient, $attributes);
    }
}
