<?php

declare(strict_types=1);

use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;

/**
 * @return array{0: Carbon, 1: Carbon}
 */
function analysisResolveDateRange(string $period, string $dateFrom, string $dateTo): array
{
    $reflection = new ReflectionClass(Analysis::class);
    $page = $reflection->newInstanceWithoutConstructor();
    $page->period = $period;
    $page->dateFrom = $dateFrom;
    $page->dateTo = $dateTo;

    $method = $reflection->getMethod('resolveDateRange');
    $method->setAccessible(true);

    /** @var array{0: Carbon, 1: Carbon} $range */
    $range = $method->invoke($page);

    return $range;
}

it('resolves weekly period to current week Monday through Sunday', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-04 12:00:00'));

    $range = analysisResolveDateRange('weekly', '', '');

    expect($range[0]->toDateString())->toBe('2026-06-01')
        ->and($range[1]->toDateString())->toBe('2026-06-07');

    Carbon::setTestNow();
});

it('resolves monthly period to current calendar month', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $range = analysisResolveDateRange('monthly', '', '');

    expect($range[0]->toDateString())->toBe('2026-06-01')
        ->and($range[1]->toDateString())->toBe('2026-06-30');

    Carbon::setTestNow();
});

it('resolves yearly period to current calendar year', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00'));

    $range = analysisResolveDateRange('yearly', '', '');

    expect($range[0]->toDateString())->toBe('2026-01-01')
        ->and($range[1]->toDateString())->toBe('2026-12-31');

    Carbon::setTestNow();
});

it('gives priority to date range over period pill when both are set', function () {
    $range = analysisResolveDateRange('yearly', '2026-03-01', '2026-03-31');

    expect($range[0]->toDateString())->toBe('2026-03-01')
        ->and($range[1]->toDateString())->toBe('2026-03-31');
});
