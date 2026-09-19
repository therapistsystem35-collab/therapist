<?php

declare(strict_types=1);

use App\Domains\Finance\DTO\IncomeStatementPeriodCriteria;
use App\Domains\Finance\DTO\TransactionsTableFilterCriteria;
use App\Domains\Finance\Support\IncomeStatementPeriodResolver;
use App\Domains\Finance\Support\TransactionsTableDateRangeResolver;
use Illuminate\Support\Carbon;

uses(Tests\TestCase::class);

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

describe('TransactionsTableDateRangeResolver', function () {

    it('resolves weekly / monthly / yearly / all from statement sync values', function (): void {
        $resolver = new TransactionsTableDateRangeResolver;

        $weekly = $resolver->resolve(new TransactionsTableFilterCriteria(filter: 'weekly'));
        $monthly = $resolver->resolve(new TransactionsTableFilterCriteria(filter: 'monthly'));
        $yearly = $resolver->resolve(new TransactionsTableFilterCriteria(filter: 'yearly'));
        $all = $resolver->resolve(new TransactionsTableFilterCriteria(filter: 'all'));

        expect($weekly[0]->toDateString())->toBe('2026-05-11')
            ->and($monthly[0]->toDateString())->toBe('2026-05-01')
            ->and($yearly[0]->toDateString())->toBe('2026-01-01')
            ->and($yearly[1]->toDateString())->toBe('2026-12-31')
            ->and($all)->toBeNull();
    });

    it('resolves custom table range when both bounds present', function (): void {
        $range = (new TransactionsTableDateRangeResolver)->resolve(
            new TransactionsTableFilterCriteria(
                filter: 'custom',
                from: '2026-03-01',
                to: '2026-03-15',
            ),
        );

        expect($range)->not->toBeNull()
            ->and($range[0]->toDateString())->toBe('2026-03-01')
            ->and($range[1]->toDateString())->toBe('2026-03-15');
    });
});
