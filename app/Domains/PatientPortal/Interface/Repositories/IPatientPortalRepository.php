<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Repositories;

use App\Domains\Patients\Models\Patient;

interface IPatientPortalRepository
{
    /**
     * Find a patient by primary key with the `user` relation eager-loaded.
     * Throws ModelNotFoundException (HTTP 404) if not found.
     */
    public function findWithUser(int $patientId): Patient;

    /**
     * Return true when $userId is either the patient's own user
     * or a linked guardian of that patient.
     */
    public function userOwnsPatient(int $userId, int $patientId): bool;
}
