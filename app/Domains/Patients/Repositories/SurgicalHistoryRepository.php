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
            ->orderBy('surgery_date')
            ->orderBy('id')
            ->get();
    }

    public function countForPatient(int $patientUserId): int
    {
        return SurgicalHistory::query()
            ->where('user_id', $patientUserId)
            ->count();
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $offset = ($safePage - 1) * $safePerPage;

        return SurgicalHistory::query()
            ->where('user_id', $patientUserId)
            ->orderBy('surgery_date')
            ->orderBy('id')
            ->offset($offset)
            ->limit($safePerPage)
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
