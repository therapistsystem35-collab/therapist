<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

/**
 * The one filter state every analytics card and chart follows: preset,
 * custom dates, comparison, current plan and therapist. The page decides what
 * to do when it changes by implementing periodChanged().
 */
trait HasAnalyticsPeriod
{
    public string $period = '30_days';

    public string $dateFrom = '';

    public string $dateTo = '';

    public bool $compare = true;

    public string $planId = '';

    public string $therapistId = '';

    abstract protected function periodChanged(): void;

    public function setPeriod(string $period): void
    {
        $this->period = $period;
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->periodChanged();
    }

    public function applyFilters(): void
    {
        $this->periodChanged();
    }

    public function clearDateRange(): void
    {
        $this->period = '30_days';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->periodChanged();
    }

    protected function nullableId(string $value): ?int
    {
        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
