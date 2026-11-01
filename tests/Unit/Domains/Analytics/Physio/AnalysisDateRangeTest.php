<?php

declare(strict_types=1);

use App\Core\Export\ResolvesPeriodDateRange;
use Carbon\Carbon;

it('resolves weekly period to current week Monday through Sunday', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-04 12:00:00'));

    $range = ResolvesPeriodDateRange::resolve('weekly', '', '');

    expect($range[0]->toDateString())->toBe('2026-06-01')
        ->and($range[1]->toDateString())->toBe('2026-06-07');

    Carbon::setTestNow();
});

it('resolves monthly period to current calendar month', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $range = ResolvesPeriodDateRange::resolve('monthly', '', '');

    expect($range[0]->toDateString())->toBe('2026-06-01')
        ->and($range[1]->toDateString())->toBe('2026-06-30');

    Carbon::setTestNow();
});

it('resolves yearly period to current calendar year', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $range = ResolvesPeriodDateRange::resolve('yearly', '', '');

    expect($range[0]->toDateString())->toBe('2026-01-01')
        ->and($range[1]->toDateString())->toBe('2026-12-31');

    Carbon::setTestNow();
});

it('gives priority to date range over period pill when both are set', function () {
    $range = ResolvesPeriodDateRange::resolve('yearly', '2026-03-01', '2026-03-31');

    expect($range[0]->toDateString())->toBe('2026-03-01')
        ->and($range[1]->toDateString())->toBe('2026-03-31');
});
