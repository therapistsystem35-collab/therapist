<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IRehabilitationRepository;
use App\Domains\Patients\Models\PreviousRehabilation;
use Illuminate\Database\Eloquent\Collection;

class RehabilitationRepository implements IRehabilitationRepository
{
    public function listForPatient(int $patientUserId): Collection
    {
        return PreviousRehabilation::query()
            ->where('user_id', $patientUserId)
            ->orderByDesc('id')
            ->get();
    }

    public function countForPatient(int $patientUserId): int
    {
        return PreviousRehabilation::query()
            ->where('user_id', $patientUserId)
            ->count();
    }

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $offset = ($safePage - 1) * $safePerPage;

        return PreviousRehabilation::query()
            ->where('user_id', $patientUserId)
            ->orderByDesc('id')
            ->offset($offset)
            ->limit($safePerPage)
            ->get();
    }

    public function findById(int $id): ?PreviousRehabilation
    {
        return PreviousRehabilation::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PreviousRehabilation
    {
        return PreviousRehabilation::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PreviousRehabilation $rehab, array $attributes): PreviousRehabilation
    {
        $rehab->update($attributes);

        return $rehab->fresh() ?? $rehab;
    }

    public function delete(PreviousRehabilation $rehab): void
    {
        $rehab->delete();
    }
}
