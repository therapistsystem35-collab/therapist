<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;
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
        try {
            [$from, $to] = CustomDateRange::requirePair((string) $this->dateFrom, (string) $this->dateTo);
        } catch (CustomDateRangeException $exception) {
            $this->dateFrom = '';
            $this->dateTo = '';
            Notification::make()
                ->title($exception->title)
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        if ($from === '' && $to === '') {
            return;
        }

        $onValidRange();
    }

    public function canApplyCustomDateRange(): bool
    {
        return ! blank($this->dateFrom) && ! blank($this->dateTo);
    }
}
