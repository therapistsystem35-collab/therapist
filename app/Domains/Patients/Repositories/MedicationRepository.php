<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Database\Eloquent\Collection;

class MedicationRepository implements IMedicationRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return MedicationHistory::query()
            ->where('user_id', $patientUserId)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MedicationHistory
    {
        return MedicationHistory::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MedicationHistory $medication, array $attributes): MedicationHistory
    {
        $medication->update($attributes);

        return $medication->fresh() ?? $medication;
    }

    public function delete(MedicationHistory $medication): void
    {
        $medication->delete();
    }

    public function findById(int $id): ?MedicationHistory
    {
        return MedicationHistory::query()->find($id);
    }
}
