<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Medication\CreateMedicationData;
use App\Domains\Patients\DTO\Medication\UpdateMedicationData;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Database\Eloquent\Collection;

interface IMedicationService
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function create(CreateMedicationData $data): MedicationHistory;

    public function update(MedicationHistory $medication, UpdateMedicationData $data): MedicationHistory;

    public function delete(MedicationHistory $medication): void;

    public function findById(int $id): ?MedicationHistory;
}
