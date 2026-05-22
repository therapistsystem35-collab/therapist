<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

interface IPatientRepository
{

    public function listForTherapist(int $therapistUserId, ?string $search = null, ?string $dob = null): Collection;

    public function searchDropdown(int $therapistId, ?string $term = null, int $limit = 5): SupportCollection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    public function patientUserEmailExists(string $email): bool;

    public function patientFileNoExists(string $fileNo): bool;

    public function createPatientUser(array $attributes): User;

    public function createPatientRecord(array $attributes): Patient;

    public function findWithUser(int $patientId): Patient;

    public function updateProfileDetails(Patient $patient, array $attributes): Patient;
}
