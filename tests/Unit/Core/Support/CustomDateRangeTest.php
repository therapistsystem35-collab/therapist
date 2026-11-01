<?php

declare(strict_types=1);

use App\Core\Support\CustomDateRange;
use App\Core\Support\CustomDateRangeException;

it('accepts an empty pair and a From date on or before To', function (): void {
    expect(CustomDateRange::requirePair('  ', ''))->toBe(['', ''])
        ->and(CustomDateRange::requirePair(' 2026-01-01 ', '2026-01-31'))->toBe(['2026-01-01', '2026-01-31'])
        ->and(CustomDateRange::optionalPair('', ''))->toBe([null, null])
        ->and(CustomDateRange::optionalPair('2026-01-01', '2026-01-31'))->toBe(['2026-01-01', '2026-01-31']);
});

it('rejects one side or a reversed pair', function (): void {
    expect(fn () => CustomDateRange::requirePair('2026-01-01', ''))
        ->toThrow(CustomDateRangeException::class, CustomDateRange::INCOMPLETE);

    expect(fn () => CustomDateRange::requirePair('2026-02-01', '2026-01-01'))
        ->toThrow(CustomDateRangeException::class, CustomDateRange::INVERTED);

    expect(CustomDateRange::optionalPair('2026-01-01', ''))->toBe([null, null])
        ->and(CustomDateRange::optionalPair('2026-02-01', '2026-01-01'))->toBe([null, null]);
});
