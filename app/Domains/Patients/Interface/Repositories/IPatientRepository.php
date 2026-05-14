<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface IPatientRepository
{

    public function listForTherapist(int $therapistUserId, ?string $search): Collection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    public function patientUserEmailExists(string $email): bool;

    public function patientFileNoExists(string $fileNo): bool;

    public function createPatientUser(array $attributes): User;

    public function createPatientRecord(array $attributes): Patient;

    public function attachPatientUserToTherapist(int $therapistUserId, int $patientUserId, array $pivotAttributes): void;

    public function findWithUser(int $patientId): Patient;

    public function updateProfileDetails(Patient $patient, array $attributes): Patient;
}
