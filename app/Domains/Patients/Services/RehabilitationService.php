<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Interface\Repositories\IRehabilitationRepository;
use App\Domains\Patients\Interface\Services\IRehabilitationService;
use App\Domains\Patients\Models\PreviousRehabilation;
use Illuminate\Database\Eloquent\Collection;

class RehabilitationService implements IRehabilitationService
{
    public function __construct(
        private readonly IRehabilitationRepository $rehabilitationRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->rehabilitationRepository->listForPatient($patientUserId);
    }

    public function countForPatient(int $patientUserId): int
    {
        return $this->rehabilitationRepository->countForPatient($patientUserId);
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->rehabilitationRepository->paginateForPatient($patientUserId, $page, $perPage);
    }

    public function findById(int $id): ?PreviousRehabilation
    {
        return $this->rehabilitationRepository->findById($id);
    }

    public function create(CreateRehabilitationData $data): PreviousRehabilation
    {
        $this->assertConditionPresent($data->condition);

        return $this->rehabilitationRepository->create([
            'user_id' => $data->patientUserId,
            'condition' => $data->condition,
            'treatment_type' => $data->treatmentType,
            'duration' => $data->duration,
            'clinic' => $data->clinic,
            'notes' => $data->notes,
        ]);
    }

    public function update(PreviousRehabilation $rehab, UpdateRehabilitationData $data): PreviousRehabilation
    {
        $this->assertConditionPresent($data->condition);

        return $this->rehabilitationRepository->update($rehab, [
            'condition' => $data->condition,
            'treatment_type' => $data->treatmentType,
            'duration' => $data->duration,
            'clinic' => $data->clinic,
            'notes' => $data->notes,
        ]);
    }

    public function delete(PreviousRehabilation $rehab): void
    {
        $this->rehabilitationRepository->delete($rehab);
    }

    private function assertConditionPresent(string $condition): void
    {
        if (trim($condition) === '') {
            throw new ClinicalHistoryRequiredFieldException('Condition is required.');
        }
    }
}
