<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories\Concerns;

use App\Domains\Injuries\Enums\CaseStatus;
use Illuminate\Database\Eloquent\Builder;

trait ConstrainsPatientOpenCases
{
    /**
     * @return list<string>
     */
    protected function openInjuryStatuses(): array
    {
        return CaseStatus::openValues();
    }

    private function constrainHasOpenCase(Builder $query): Builder
    {
        return $query->whereHas(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', CaseStatus::openValues()),
        );
    }

    private function constrainHasNoOpenCase(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', CaseStatus::openValues()),
        );
    }
}
