<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface IAdminPatientRepository
{
    public function listWithFilters(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        int $page = 1,
    ): LengthAwarePaginator;

    public function countAllWithFilters(AdminPatientFilterData $filters): int;

    public function listAllWithFilters(AdminPatientFilterData $filters): Collection;

    /**
     * Unfiltered admin list totals for the Patients stat cards.
     *
     * @return array{
     *     total: int,
     *     active: int,
     *     disabled: int,
     *     open: int,
     *     closed: int
     * }
     */
    public function countByStatus(): array;

    public function findWithIdentity(int $patientId): ?User;

    public function updateUserIdentity(int $userId, array $data): void;

    /**
     * @return Collection<int, \App\Domains\Patients\Models\GuardianPatient>
     */
    public function listGuardianLinks(int $patientId): Collection;
}
