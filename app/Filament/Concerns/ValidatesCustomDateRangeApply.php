<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Notifications\Notification;

/**
 * Pattern C — custom date range Apply validation for Analytics / Analysis / Income.
 *
 * Period pills stay immediate. Custom From/To require both dates + Apply.
 * Incomplete ranges must not silently fall back to the period pill.
 */
trait ValidatesCustomDateRangeApply
{
    /**
     * @param  callable(): void  $onValidRange
     */
    protected function applyCustomDateRangeOrNotify(callable $onValidRange): void
    {
        $fromBlank = blank($this->dateFrom);
        $toBlank = blank($this->dateTo);

        if ($fromBlank && $toBlank) {
            return;
        }

        if ($fromBlank || $toBlank) {
            $this->dateFrom = '';
            $this->dateTo = '';
            Notification::make()
                ->title('Incomplete date range')
                ->body('Set both From and To dates, then click Apply — or use a period pill.')
                ->danger()
                ->send();

            return;
        }

        if ((string) $this->dateFrom > (string) $this->dateTo) {
            $this->dateFrom = '';
            $this->dateTo = '';
            Notification::make()
                ->title('Invalid date range')
                ->body('From date must be on or before To date.')
                ->danger()
                ->send();

            return;
        }

        $onValidRange();
    }

    public function canApplyCustomDateRange(): bool
    {
        return ! blank($this->dateFrom) && ! blank($this->dateTo);
    }
}
