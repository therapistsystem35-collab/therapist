<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\AdminCreatePatientData;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\DTO\Patient\AdminUpdatePatientIdentityData;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAdminPatientService
{
    public function list(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator;

    public function stats(): array;

    public function find(int $patientId): User;

    public function setActiveStatus(int $patientId, bool $active): void;

    public function deletePatient(int $userId): void;

    public function hasClinicalData(int $userId): bool;

    public function updateIdentity(int $userId, AdminUpdatePatientIdentityData $data, ?int $patientRecordId = null): void;

    public function searchUsersForCreate(array $criteria): array;
}
