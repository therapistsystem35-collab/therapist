<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Repositories;

use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Interface\Repositories\IPatientPortalRepository;

final class PatientPortalRepository implements IPatientPortalRepository
{
    public function findWithUser(int $patientId): Patient
    {
        /** @var Patient */
        return Patient::query()->with('user')->findOrFail($patientId);
    }

    public function userOwnsPatient(int $userId, int $patientId): bool
    {
        $patient = Patient::query()->find($patientId);

        if ($patient === null) {
            return false;
        }

        if ((int) $patient->user_id === $userId) {
            return true;
        }

        return GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $userId)
            ->where('patient_id', $patientId)
            ->exists();
    }
}
