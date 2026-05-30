<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Models\Patient;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAdminPatientService
{
    public function list(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator;

    public function stats(): array;

    public function find(int $patientId): Patient;

    public function setActiveStatus(int $patientId, bool $active): void;
}
