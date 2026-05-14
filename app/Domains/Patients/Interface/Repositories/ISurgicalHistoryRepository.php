<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\SurgicalHistory;
use Illuminate\Database\Eloquent\Collection;

interface ISurgicalHistoryRepository
{
    public function listForPatient(int $patientUserId): Collection;

    public function findById(int $id): ?SurgicalHistory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SurgicalHistory;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(SurgicalHistory $surgicalHistory, array $attributes): SurgicalHistory;

    public function delete(SurgicalHistory $surgicalHistory): void;
}
