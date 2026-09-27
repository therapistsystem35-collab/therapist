<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Models\MedicationHistory;
use App\Domains\Patients\Repositories\Concerns\PatientOwnedCrud;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-use PatientOwnedCrud<MedicationHistory>
 */
class MedicationRepository
{
    /** @use PatientOwnedCrud<MedicationHistory> */
    use PatientOwnedCrud;

    protected function modelClass(): string
    {
        return MedicationHistory::class;
    }

    /**
     * @param  Builder<MedicationHistory>  $query
     * @return Builder<MedicationHistory>
     */
    protected function applyDefaultOrder(Builder $query): Builder
    {
        return $query->orderBy('start_date')->orderBy('id');
    }
}
