<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Interface\Repositories\ISurgicalHistoryRepository;
use App\Domains\Patients\Interface\Services\ISurgicalHistoryService;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Database\Eloquent\Collection;

class SurgicalHistoryService implements ISurgicalHistoryService
{
    public function __construct(
        private readonly ISurgicalHistoryRepository $surgicalHistoryRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->surgicalHistoryRepository->listForPatient($patientUserId);
    }

    public function findById(int $id): ?SurgicalHistory
    {
        return $this->surgicalHistoryRepository->findById($id);
    }

    public function create(CreateSurgicalHistoryData $data): SurgicalHistory
    {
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
        return $this->surgicalHistoryRepository->update($surgicalHistory, [
            'surgery_name' => $data->surgeryName,
            'surgery_date' => $data->surgeryDate,
            'hospital' => $data->hospital,
            'surgeon' => $data->surgeon,
            'notes' => $data->notes,
        ]);
    }

    public function delete(SurgicalHistory $surgicalHistory): void
    {
        $this->surgicalHistoryRepository->delete($surgicalHistory);
    }
}
