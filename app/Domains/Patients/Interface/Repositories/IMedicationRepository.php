<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Database\Eloquent\Collection;

interface IMedicationRepository
{
    public function listForPatient(int $patientUserId): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MedicationHistory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MedicationHistory $medication, array $attributes): MedicationHistory;

    public function delete(MedicationHistory $medication): void;

    public function findById(int $id): ?MedicationHistory;
}
