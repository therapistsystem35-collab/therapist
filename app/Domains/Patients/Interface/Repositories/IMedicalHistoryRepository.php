<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Database\Eloquent\Collection;

interface IMedicalHistoryRepository
{
    public function listForPatient(int $patientUserId): Collection;

    public function countChronicForPatient(int $patientUserId): int;

    public function countAllergiesForPatient(int $patientUserId): int;

    public function paginateChronicForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function paginateAllergiesForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function findChronicPageForPatient(int $patientUserId, int $recordId, int $perPage): int;

    public function findAllergyPageForPatient(int $patientUserId, int $recordId, int $perPage): int;

    public function findById(int $id): ?MedicalHistory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MedicalHistory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MedicalHistory $medicalHistory, array $attributes): MedicalHistory;

    public function delete(MedicalHistory $medicalHistory): void;
}
