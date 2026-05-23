<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Collection;

interface IPatientService
{
    public function createForTherapist(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient;

    public function updateProfileDetails(Patient $patient, UpdatePatientProfileDetailsData $data): Patient;

    public function listForTherapist(int $therapistUserId, ?string $search = null, ?string $dob = null, ?string $status = null): Collection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    /**
     * Force-deactivate a patient. Aborts 403 if the patient is not owned
     * by the given therapist profile.
     */
    public function deactivatePatient(int $patientId, int $therapistProfileId): void;

    /**
     * Clear a manual deactivation. The patient may still show as
     * Inactive in the UI if they have no open cases (the
     * isEffectivelyActive derived attribute decides display).
     */
    public function reactivatePatient(int $patientId, int $therapistProfileId): void;
}
