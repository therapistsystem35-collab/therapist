<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Models\Patient;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAdminPatientRepository
{
    public function listWithFilters(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator;

    public function countByStatus(): array;

    public function findWithIdentity(int $patientId): ?Patient;

    public function updateActiveStatus(int $patientId, bool $active): void;
}
