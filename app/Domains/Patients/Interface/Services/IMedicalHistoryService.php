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

    public function findById(int $id): ?MedicalHistory;

    public function create(CreateMedicalHistoryData $data): MedicalHistory;

    public function update(MedicalHistory $medicalHistory, UpdateMedicalHistoryData $data): MedicalHistory;

    public function delete(MedicalHistory $medicalHistory): void;
}
