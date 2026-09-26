<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Repositories\MedicationRepository;
use App\Domains\Patients\Services\Concerns\ForwardsPatientOwnedCrud;

/**
 * @phpstan-use ForwardsPatientOwnedCrud<MedicationHistory, MedicationRepository>
 */
class MedicationService
{
    /** @use ForwardsPatientOwnedCrud<MedicationHistory, MedicationRepository> */
    use ForwardsPatientOwnedCrud;

    public function __construct(
        private readonly MedicationRepository $medicationRepository,
    ) {}

    protected function patientOwnedRepository(): MedicationRepository
    {
        return $this->medicationRepository;
    }

    public function create(CreateMedicationData $data): MedicationHistory
    {
        $this->assertValidDateRange($data->startDate, $data->endDate);

        return $this->medicationRepository->create([
            'user_id' => $data->patientUserId,
            'medicationm_name' => $data->medicationName,
            'dosage' => $data->dosage,
            'frequency' => $data->frequency,
            'start_date' => $data->startDate,
            'end_date' => $data->endDate,
        ]);
    }

    public function update(MedicationHistory $medication, UpdateMedicationData $data): MedicationHistory
    {
        $this->assertValidDateRange($data->startDate, $data->endDate);

        return $this->medicationRepository->update($medication, [
            'medicationm_name' => $data->medicationName,
            'dosage' => $data->dosage,
            'frequency' => $data->frequency,
            'start_date' => $data->startDate,
            'end_date' => $data->endDate,
        ]);
    }

    private function assertValidDateRange(?string $startDate, ?string $endDate): void
    {
        $start = trim((string) ($startDate ?? ''));
        $end = trim((string) ($endDate ?? ''));

        if ($start === '' || $end === '') {
            return;
        }

        if ($end < $start) {
            throw new MedicationEndDateBeforeStartDateException;
        }
    }
}
