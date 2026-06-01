<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Users\Models\User;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

interface IAdminPatientRepository
{
    public function listWithFilters(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator;

    public function countAllWithFilters(AdminPatientFilterData $filters): int;

    public function listAllWithFilters(AdminPatientFilterData $filters): Collection;

    public function countByStatus(): array;

    public function findWithIdentity(int $patientId): ?User;

    public function updateActiveStatus(int $patientId, bool $active): void;

    public function deletePatient(int $userId): void;

    public function hasClinicalData(int $userId): bool;

    public function updateUserIdentity(int $userId, array $data): void;

    public function updatePatientNationality(int $patientId, ?string $nationality): void;
}
