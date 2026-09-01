<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Models\MedicationHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MedicationRepository implements IMedicationRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return $this->patientQuery($patientUserId)->get();
    }

    public function countForPatient(int $patientUserId): int
    {
        return MedicationHistory::query()
            ->where('user_id', $patientUserId)
            ->count();
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $offset = ($safePage - 1) * $safePerPage;

        return $this->patientQuery($patientUserId)
            ->offset($offset)
            ->limit($safePerPage)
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

    /**
     * @return Builder<MedicationHistory>
     */
    private function patientQuery(int $patientUserId): Builder
    {
        return MedicationHistory::query()
            ->where('user_id', $patientUserId)
            ->orderBy('start_date')
            ->orderBy('id');
    }
}
