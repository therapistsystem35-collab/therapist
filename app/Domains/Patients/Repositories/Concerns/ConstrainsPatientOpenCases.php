<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait ConstrainsPatientOpenCases
{
    /** @var list<string> */
    private const OPEN_INJURY_STATUSES = ['active', 'on_hold'];

    /**
     * @return list<string>
     */
    protected function openInjuryStatuses(): array
    {
        return self::OPEN_INJURY_STATUSES;
    }

    private function constrainHasOpenCase(Builder $query): Builder
    {
        return $query->whereHas(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', self::OPEN_INJURY_STATUSES),
        );
    }

    private function constrainHasNoOpenCase(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', self::OPEN_INJURY_STATUSES),
        );
    }
}
