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

    public function listForTherapist(int $therapistUserId, ?string $search = null, ?string $dob = null): Collection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;
}
