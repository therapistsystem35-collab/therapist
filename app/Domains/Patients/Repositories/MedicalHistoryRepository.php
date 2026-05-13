<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IMedicalHistoryRepository;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Database\Eloquent\Collection;

class MedicalHistoryRepository implements IMedicalHistoryRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return MedicalHistory::query()
            ->where('user_id', $patientUserId)
            ->orderByDesc('id')
            ->get();
    }

    public function findById(int $id): ?MedicalHistory
    {
        return MedicalHistory::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MedicalHistory
    {
        return MedicalHistory::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(MedicalHistory $medicalHistory, array $attributes): MedicalHistory
    {
        $medicalHistory->update($attributes);

        return $medicalHistory->fresh() ?? $medicalHistory;
    }

    public function delete(MedicalHistory $medicalHistory): void
    {
        $medicalHistory->delete();
    }
}
