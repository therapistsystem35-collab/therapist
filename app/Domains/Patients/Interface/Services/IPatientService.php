<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Models\Patient;

interface IPatientService
{
    public function createForTherapist(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient;

    public function updateProfileDetails(
        Patient $patient,
        UpdatePatientProfileDetailsData $data,
        bool $skipUserIdentity = false,
    ): Patient;

    /**
     * Partial patient-row update for a single profile section.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateProfileAttributes(Patient $patient, array $attributes): Patient;

    public function updateSleepPattern(Patient $patient, ?string $sleepPattern): Patient;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    /**
     * Force-deactivate a patient. Aborts 403 if the patient is not owned
     * by the given therapist user.
     */
    public function deactivatePatient(int $patientId, int $therapistUserId): void;

    /**
     * Clear a manual deactivation. The patient may still show as
     * Inactive in the UI if they have no open cases (the
     * isEffectivelyActive derived attribute decides display).
     */
    public function reactivatePatient(int $patientId, int $therapistUserId): void;

    public function hasClinicalData(int $patientId): bool;

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts;

}
