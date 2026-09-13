<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Repositories\SurgicalHistoryRepository;
use App\Domains\Patients\Services\Concerns\ForwardsPatientOwnedCrud;

/**
 * @phpstan-use ForwardsPatientOwnedCrud<SurgicalHistory, SurgicalHistoryRepository>
 */
class SurgicalHistoryService
{
    /** @use ForwardsPatientOwnedCrud<SurgicalHistory, SurgicalHistoryRepository> */
    use ForwardsPatientOwnedCrud;

    public function __construct(
        private readonly SurgicalHistoryRepository $surgicalHistoryRepository,
    ) {}

    protected function patientOwnedRepository(): SurgicalHistoryRepository
    {
        return $this->surgicalHistoryRepository;
    }

    public function create(CreateSurgicalHistoryData $data): SurgicalHistory
    {
        $this->assertSurgeryNamePresent($data->surgeryName);

        return $this->surgicalHistoryRepository->create([
            'user_id' => $data->patientUserId,
            'surgery_name' => $data->surgeryName,
            'surgery_date' => $data->surgeryDate,
            'hospital' => $data->hospital,
            'surgeon' => $data->surgeon,
            'notes' => $data->notes,
        ]);
    }

    public function update(SurgicalHistory $surgicalHistory, UpdateSurgicalHistoryData $data): SurgicalHistory
    {
        $this->assertSurgeryNamePresent($data->surgeryName);

        return $this->surgicalHistoryRepository->update($surgicalHistory, [
            'surgery_name' => $data->surgeryName,
            'surgery_date' => $data->surgeryDate,
            'hospital' => $data->hospital,
            'surgeon' => $data->surgeon,
            'notes' => $data->notes,
        ]);
    }

    private function assertSurgeryNamePresent(string $surgeryName): void
    {
        if (trim($surgeryName) === '') {
            throw new ClinicalHistoryRequiredFieldException('Surgery name is required.');
        }
    }
}
