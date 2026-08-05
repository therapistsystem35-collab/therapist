<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\MedicalHistory\CreateMedicalHistoryData;
use App\Domains\Patients\DTO\MedicalHistory\UpdateMedicalHistoryData;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Database\Eloquent\Collection;

interface IMedicalHistoryService
{
    public function listForPatient(int $patientUserId): Collection;

    public function countChronicForPatient(int $patientUserId): int;

    public function countAllergiesForPatient(int $patientUserId): int;

    public function paginateChronicForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function paginateAllergiesForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function findChronicPageForPatient(int $patientUserId, int $recordId, int $perPage): int;

    public function findAllergyPageForPatient(int $patientUserId, int $recordId, int $perPage): int;

    public function findById(int $id): ?MedicalHistory;

    public function create(CreateMedicalHistoryData $data): MedicalHistory;

    public function update(MedicalHistory $medicalHistory, UpdateMedicalHistoryData $data): MedicalHistory;

    public function delete(MedicalHistory $medicalHistory): void;
}
