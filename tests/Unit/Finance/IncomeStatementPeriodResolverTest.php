<?php

declare(strict_types=1);

use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-05-13 15:30:00')); // Wednesday
});

afterEach(function (): void {
    Carbon::setTestNow();
});

describe('IncomeStatementPeriodResolver', function () {

    it('resolves monthly to current month with week bucket', function (): void {
        $range = (new IncomeStatementPeriodResolver)->resolve(
            new IncomeStatementPeriodCriteria(period: 'monthly'),
        );

        expect($range->from->toDateString())->toBe('2026-05-01')
            ->and($range->to->toDateString())->toBe('2026-05-31')
            ->and($range->bucket)->toBe('week');
    });

    it('resolves weekly to Mon–Sun with day bucket', function (): void {
        $range = (new IncomeStatementPeriodResolver)->resolve(
            new IncomeStatementPeriodCriteria(period: 'weekly'),
        );

        expect($range->from->toDateString())->toBe('2026-05-11')
            ->and($range->to->toDateString())->toBe('2026-05-17')
            ->and($range->bucket)->toBe('day');
    });

    it('resolves yearly to calendar year with month bucket', function (): void {
        $range = (new IncomeStatementPeriodResolver)->resolve(
            new IncomeStatementPeriodCriteria(period: 'yearly'),
        );

        expect($range->from->toDateString())->toBe('2026-01-01')
            ->and($range->to->toDateString())->toBe('2026-12-31')
            ->and($range->bucket)->toBe('month');
    });

    it('uses custom range with day bucket when both dates set', function (): void {
        $range = (new IncomeStatementPeriodResolver)->resolve(
            new IncomeStatementPeriodCriteria(
                period: 'monthly',
                dateFrom: '2026-04-01',
                dateTo: '2026-04-10',
            ),
        );

        expect($range->from->toDateString())->toBe('2026-04-01')
            ->and($range->to->toDateString())->toBe('2026-04-10')
            ->and($range->bucket)->toBe('day');
    });
});
