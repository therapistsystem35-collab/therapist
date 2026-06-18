<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\DTO\Patient\UpdatePatientProfileDetailsData;
use App\Domains\Patients\Models\Patient;

interface IPatientService
{
    public function createForTherapist(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient;

    public function updateProfileDetails(Patient $patient, UpdatePatientProfileDetailsData $data): Patient;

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

    public function hasClinicalData(int $patientId): bool;

    /**
     * Transition reports_access_status: pending → approved.
     * No-op (no throw) if already approved or declined.
     * 403 if $userId is not the patient's own user nor a linked guardian.
     */
    public function approveReportsAccess(int $patientId, int $userId): void;

    /**
     * Transition reports_access_status: pending → declined.
     * No-op (no throw) if already approved or declined.
     * 403 if $userId is not the patient's own user nor a linked guardian.
     */
    public function declineReportsAccess(int $patientId, int $userId): void;
}
