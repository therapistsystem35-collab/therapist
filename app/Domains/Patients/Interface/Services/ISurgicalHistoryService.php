<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\SurgicalHistory\CreateSurgicalHistoryData;
use App\Domains\Patients\DTO\SurgicalHistory\UpdateSurgicalHistoryData;
use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Database\Eloquent\Collection;

interface ISurgicalHistoryService
{
    public function listForPatient(int $patientUserId): Collection;

    public function countForPatient(int $patientUserId): int;

    public function paginateForPatient(int $patientUserId, int $page, int $perPage): Collection;

    public function findById(int $id): ?SurgicalHistory;

    public function create(CreateSurgicalHistoryData $data): SurgicalHistory;

    public function update(SurgicalHistory $surgicalHistory, UpdateSurgicalHistoryData $data): SurgicalHistory;

    public function delete(SurgicalHistory $surgicalHistory): void;
}
