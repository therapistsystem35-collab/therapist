<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Repositories\RehabilitationRepository;
use App\Domains\Patients\Services\Concerns\ForwardsPatientOwnedCrud;

/**
 * @phpstan-use ForwardsPatientOwnedCrud<PreviousRehabilation, RehabilitationRepository>
 */
class RehabilitationService
{
    /** @use ForwardsPatientOwnedCrud<PreviousRehabilation, RehabilitationRepository> */
    use ForwardsPatientOwnedCrud;

    public function __construct(
        private readonly RehabilitationRepository $rehabilitationRepository,
    ) {}

    protected function patientOwnedRepository(): RehabilitationRepository
    {
        return $this->rehabilitationRepository;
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

    private function assertConditionPresent(string $condition): void
    {
        if (trim($condition) === '') {
            throw new ClinicalHistoryRequiredFieldException('Condition is required.');
        }
    }
}
