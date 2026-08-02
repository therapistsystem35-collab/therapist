<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Rehabilitation\CreateRehabilitationData;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Models\PreviousRehabilation;
use Illuminate\Database\Eloquent\Collection;

interface IRehabilitationService
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function findById(int $id): ?PreviousRehabilation;

    public function create(CreateRehabilitationData $data): PreviousRehabilation;

    public function update(PreviousRehabilation $rehab, UpdateRehabilitationData $data): PreviousRehabilation;

    public function delete(PreviousRehabilation $rehab): void;
}
