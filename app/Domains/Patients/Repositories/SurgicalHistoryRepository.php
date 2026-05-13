<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\ISurgicalHistoryRepository;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Database\Eloquent\Collection;

class SurgicalHistoryRepository implements ISurgicalHistoryRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return SurgicalHistory::query()
            ->where('user_id', $patientUserId)
            ->orderByDesc('surgery_date')
            ->get();
    }

    public function findById(int $id): ?SurgicalHistory
    {
        return SurgicalHistory::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SurgicalHistory
    {
        return SurgicalHistory::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(SurgicalHistory $surgicalHistory, array $attributes): SurgicalHistory
    {
        $surgicalHistory->update($attributes);

        return $surgicalHistory->fresh() ?? $surgicalHistory;
    }

    public function delete(SurgicalHistory $surgicalHistory): void
    {
        $surgicalHistory->delete();
    }
}
