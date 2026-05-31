<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAdminPatientRepository
{
    public function listWithFilters(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator;

    public function countByStatus(): array;

    public function findWithIdentity(int $patientId): ?User;

    public function updateActiveStatus(int $patientId, bool $active): void;

    public function deletePatient(int $userId): void;

    public function updateUserIdentity(int $userId, array $data): void;

    public function updatePatientNationality(int $patientId, ?string $nationality): void;
}
