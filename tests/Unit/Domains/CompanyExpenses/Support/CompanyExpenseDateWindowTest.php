<?php

declare(strict_types=1);

use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;
use App\Domains\CompanyExpenses\Support\CompanyExpenseDateWindow;
use Illuminate\Support\Carbon;

it('maps period pills onto a closed date window', function (): void {
    Carbon::setTestNow('2026-11-01');

    expect(CompanyExpenseDateWindow::bounds('last_7'))->toBe(['last_7', '2026-10-26', '2026-11-01'])
        ->and(CompanyExpenseDateWindow::bounds('last_30'))->toBe(['last_30', '2026-10-03', '2026-11-01'])
        ->and(CompanyExpenseDateWindow::bounds('last_90'))->toBe(['last_90', '2026-08-04', '2026-11-01'])
        ->and(CompanyExpenseDateWindow::bounds('nope'))->toBe(['all', null, null]);

    Carbon::setTestNow();
});

it('keeps an incomplete custom range off the list and rejects it on a query', function (): void {
    expect(CompanyExpenseDateWindow::bounds('custom', '2026-01-01', ''))->toBe(['custom', null, null])
        ->and(CompanyExpenseDateWindow::bounds('custom', '', ''))->toBe(['custom', null, null])
        ->and(CompanyExpenseDateWindow::resolve('custom'))->toBe(['custom', null, null]);

    expect(fn () => CompanyExpenseDateWindow::resolve('custom', '2026-01-01', ''))
        ->toThrow(CustomDateRangeException::class, CustomDateRange::INCOMPLETE);

    expect(fn () => CompanyExpenseDateWindow::resolve('custom', '2026-02-01', '2026-01-01'))
        ->toThrow(CustomDateRangeException::class, CustomDateRange::INVERTED);

    expect(CompanyExpenseDateWindow::resolve('custom', '2026-01-01', '2026-01-31'))
        ->toBe(['custom', '2026-01-01', '2026-01-31']);
});
