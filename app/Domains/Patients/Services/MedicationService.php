<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Exceptions\MedicationEndDateBeforeStartDateException;
use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Interface\Services\IMedicationService;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Database\Eloquent\Collection;

class MedicationService implements IMedicationService
{
    public function __construct(
        private readonly IMedicationRepository $medicationRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->medicationRepository->listForPatient($patientUserId);
    }

    public function countForPatient(int $patientUserId): int
    {
        return $this->medicationRepository->countForPatient($patientUserId);
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->medicationRepository->paginateForPatient($patientUserId, $page, $perPage);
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

    public function delete(MedicationHistory $medication): void
    {
        $this->medicationRepository->delete($medication);
    }

    public function findById(int $id): ?MedicationHistory
    {
        return $this->medicationRepository->findById($id);
    }

    private function assertValidDateRange(?string $startDate, ?string $endDate): void
    {
        $start = trim((string) ($startDate ?? ''));
        $end = trim((string) ($endDate ?? ''));

        if ($start === '' || $end === '') {
            return;
        }

        if ($end < $start) {
            throw new MedicationEndDateBeforeStartDateException();
        }
    }
}
