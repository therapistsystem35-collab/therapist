<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IMedicalHistoryRepository;
use App\Domains\Patients\Models\MedicalHistory;
use Illuminate\Database\Eloquent\Builder;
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

    public function countChronicForPatient(int $patientUserId): int
    {
        return $this->chronicQuery($patientUserId)->count();
    }

    public function countAllergiesForPatient(int $patientUserId): int
    {
        return $this->allergyQuery($patientUserId)->count();
    }

    public function paginateChronicForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->paginateQuery(
            $this->chronicQuery($patientUserId),
            $page,
            $perPage,
        );
    }

    public function paginateAllergiesForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        return $this->paginateQuery(
            $this->allergyQuery($patientUserId),
            $page,
            $perPage,
        );
    }

    public function findChronicPageForPatient(int $patientUserId, int $recordId, int $perPage): int
    {
        return $this->findPageForRecord(
            $this->chronicQuery($patientUserId),
            $patientUserId,
            $recordId,
            $perPage,
        );
    }

    public function findAllergyPageForPatient(int $patientUserId, int $recordId, int $perPage): int
    {
        return $this->findPageForRecord(
            $this->allergyQuery($patientUserId),
            $patientUserId,
            $recordId,
            $perPage,
        );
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

    /**
     * @return Builder<MedicalHistory>
     */
    private function chronicQuery(int $patientUserId): Builder
    {
        return MedicalHistory::query()
            ->where('user_id', $patientUserId)
            ->whereNotNull('chronic_disease')
            ->orderByDesc('id');
    }

    /**
     * @return Builder<MedicalHistory>
     */
    private function allergyQuery(int $patientUserId): Builder
    {
        return MedicalHistory::query()
            ->where('user_id', $patientUserId)
            ->whereNotNull('allergies')
            ->orderByDesc('id');
    }

    /**
     * @param  Builder<MedicalHistory>  $query
     */
    private function paginateQuery(Builder $query, int $page, int $perPage): Collection
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $offset = ($safePage - 1) * $safePerPage;

        return $query
            ->offset($offset)
            ->limit($safePerPage)
            ->get();
    }

    /**
     * @param  Builder<MedicalHistory>  $query
     */
    private function findPageForRecord(
        Builder $query,
        int $patientUserId,
        int $recordId,
        int $perPage,
    ): int {
        $record = $this->findById($recordId);
        if (! $record instanceof MedicalHistory || $record->user_id !== $patientUserId) {
            return 1;
        }

        $position = (clone $query)
            ->where('id', '>', $record->id)
            ->count();

        return (int) floor($position / max(1, $perPage)) + 1;
    }
}
