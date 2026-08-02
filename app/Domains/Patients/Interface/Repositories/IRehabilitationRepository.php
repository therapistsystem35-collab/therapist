<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\PreviousRehabilation;
use Illuminate\Database\Eloquent\Collection;

interface IRehabilitationRepository
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function findById(int $id): ?PreviousRehabilation;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PreviousRehabilation;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PreviousRehabilation $rehab, array $attributes): PreviousRehabilation;

    public function delete(PreviousRehabilation $rehab): void;
}
