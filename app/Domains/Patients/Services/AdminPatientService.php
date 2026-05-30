<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Interface\Services\IAdminPatientService;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class AdminPatientService implements IAdminPatientService
{
    public function __construct(
        private readonly IAdminPatientRepository $repository,
    ) {}

    public function list(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->repository->listWithFilters($filters, $perPage);
    }

    public function stats(): array
    {
        return $this->repository->countByStatus();
    }

    public function find(int $patientId): Patient
    {
        $patient = $this->repository->findWithIdentity($patientId);

        if ($patient === null) {
            throw (new ModelNotFoundException())->setModel(Patient::class, [$patientId]);
        }

        return $patient;
    }

    public function setActiveStatus(int $patientId, bool $active): void
    {
        $this->repository->updateActiveStatus($patientId, $active);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $active ? 'patient.enabled' : 'patient.disabled',
            'entity_type' => Patient::class,
            'entity_id' => $patientId,
        ]);
    }
}
