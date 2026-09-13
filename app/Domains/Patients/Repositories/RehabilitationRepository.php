<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Repositories\Concerns\PatientOwnedCrud;
use Illuminate\Database\Eloquent\Builder;

/**
 * @phpstan-use PatientOwnedCrud<PreviousRehabilation>
 */
class RehabilitationRepository
{
    /** @use PatientOwnedCrud<PreviousRehabilation> */
    use PatientOwnedCrud;

    protected function modelClass(): string
    {
        return PreviousRehabilation::class;
    }

    /**
     * @param  Builder<PreviousRehabilation>  $query
     * @return Builder<PreviousRehabilation>
     */
    protected function applyDefaultOrder(Builder $query): Builder
    {
        return $query->orderBy('id');
    }
}
