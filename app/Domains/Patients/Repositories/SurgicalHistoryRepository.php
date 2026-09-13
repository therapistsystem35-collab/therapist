<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Models\SurgicalHistory;
use App\Domains\Patients\Repositories\Concerns\PatientOwnedCrud;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-use PatientOwnedCrud<SurgicalHistory>
 */
class SurgicalHistoryRepository
{
    /** @use PatientOwnedCrud<SurgicalHistory> */
    use PatientOwnedCrud;

    protected function modelClass(): string
    {
        return SurgicalHistory::class;
    }

    /**
     * @param  Builder<SurgicalHistory>  $query
     * @return Builder<SurgicalHistory>
     */
    protected function applyDefaultOrder(Builder $query): Builder
    {
        return $query->orderBy('surgery_date')->orderBy('id');
    }
}
