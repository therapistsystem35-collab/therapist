<?php

declare(strict_types=1);

use App\Domains\Finance\Support\CurrencyHelper;

it('formats storage amounts for editable form entry without a currency symbol', function (): void {
    expect(CurrencyHelper::formatAmountForEntry(10.5, 'USD', 90000.0))->toBe('10.50')
        ->and(CurrencyHelper::formatAmountForEntry(1.0, 'LBP', 90000.0))->toBe('90000');
});
