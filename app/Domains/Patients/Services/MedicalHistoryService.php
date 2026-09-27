<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Exceptions\ClinicalHistoryRequiredFieldException;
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

    public function countChronicForPatient(int $patientUserId): int
    {
        return $this->medicalHistoryRepository->countChronicForPatient($patientUserId);
    }

    public function countAllergiesForPatient(int $patientUserId): int
    {
        return $this->medicalHistoryRepository->countAllergiesForPatient($patientUserId);
    }

    public function paginateChronicForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->medicalHistoryRepository->paginateChronicForPatient($patientUserId, $page, $perPage);
    }

    public function paginateAllergiesForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->medicalHistoryRepository->paginateAllergiesForPatient($patientUserId, $page, $perPage);
    }

    public function findChronicPageForPatient(int $patientUserId, int $recordId, int $perPage): int
    {
        return $this->medicalHistoryRepository->findChronicPageForPatient($patientUserId, $recordId, $perPage);
    }

    public function findAllergyPageForPatient(int $patientUserId, int $recordId, int $perPage): int
    {
        return $this->medicalHistoryRepository->findAllergyPageForPatient($patientUserId, $recordId, $perPage);
    }

    public function findById(int $id): ?MedicalHistory
    {
        return $this->medicalHistoryRepository->findById($id);
    }

    public function create(CreateMedicalHistoryData $data): MedicalHistory
    {
        $this->assertRequiredClinicalContent($data->chronicDisease, $data->allergies);

        return $this->medicalHistoryRepository->create([
            'user_id' => $data->patientUserId,
            'chronic_disease' => $data->chronicDisease,
            'allergies' => $data->allergies,
            'since' => $data->since,
            'notes' => $data->notes,
        ]);
    }

    public function update(MedicalHistory $medicalHistory, UpdateMedicalHistoryData $data): MedicalHistory
    {
        $this->assertRequiredClinicalContent($data->chronicDisease, $data->allergies);

        return $this->medicalHistoryRepository->update($medicalHistory, [
            'chronic_disease' => $data->chronicDisease,
            'allergies' => $data->allergies,
            'since' => $data->since,
            'notes' => $data->notes,
        ]);
    }

    public function delete(MedicalHistory $medicalHistory): void
    {
        $this->medicalHistoryRepository->delete($medicalHistory);
    }

    private function assertRequiredClinicalContent(?string $chronicDisease, ?string $allergies): void
    {
        $hasChronic = trim((string) ($chronicDisease ?? '')) !== '';
        $hasAllergy = trim((string) ($allergies ?? '')) !== '';

        if (! $hasChronic && ! $hasAllergy) {
            throw new ClinicalHistoryRequiredFieldException(
                'A chronic condition or allergy must be provided.',
            );
        }
    }
}
