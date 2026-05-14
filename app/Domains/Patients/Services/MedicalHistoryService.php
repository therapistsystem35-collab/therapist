<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Interface\Repositories\IMedicalHistoryRepository;
use App\Domains\Patients\Interface\Services\IMedicalHistoryService;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Database\Eloquent\Collection;

class MedicalHistoryService implements IMedicalHistoryService
{
    public function __construct(
        private readonly IMedicalHistoryRepository $medicalHistoryRepository,
    ) {}

    public function listForPatient(int $patientUserId): Collection
    {
        return $this->medicalHistoryRepository->listForPatient($patientUserId);
    }

    public function findById(int $id): ?MedicalHistory
    {
        return $this->medicalHistoryRepository->findById($id);
    }

    public function create(CreateMedicalHistoryData $data): MedicalHistory
    {
        return $this->medicalHistoryRepository->create([
            'user_id' => $data->patientUserId,
            'chronic_disease' => $data->chronicDisease,
            'allergies' => $data->allergies,
            'family_history' => $data->familyHistory,
            'smoking_status' => $data->smokingStatus,
            'alchohol_use' => $data->alchoholUse,
            'blood_type' => $data->bloodType,
            'notes' => $data->notes,
        ]);
    }

    public function update(MedicalHistory $medicalHistory, UpdateMedicalHistoryData $data): MedicalHistory
    {
        return $this->medicalHistoryRepository->update($medicalHistory, [
            'chronic_disease' => $data->chronicDisease,
            'allergies' => $data->allergies,
            'family_history' => $data->familyHistory,
            'smoking_status' => $data->smokingStatus,
            'alchohol_use' => $data->alchoholUse,
            'blood_type' => $data->bloodType,
            'notes' => $data->notes,
        ]);
    }

    public function delete(MedicalHistory $medicalHistory): void
    {
        $this->medicalHistoryRepository->delete($medicalHistory);
    }
}
