<?php

declare(strict_types=1);

use App\Domains\Patients\Support\SectionPaginationHelper;

it('calculates last page correctly', function (): void {
    expect(SectionPaginationHelper::lastPage(0, 10))->toBe(1)
        ->and(SectionPaginationHelper::lastPage(5, 10))->toBe(1)
        ->and(SectionPaginationHelper::lastPage(10, 10))->toBe(1)
        ->and(SectionPaginationHelper::lastPage(11, 10))->toBe(2)
        ->and(SectionPaginationHelper::lastPage(25, 10))->toBe(3)
        ->and(SectionPaginationHelper::lastPage(25, 0))->toBe(25);
});

it('calculates effective page clamped between 1 and last page', function (): void {
    expect(SectionPaginationHelper::effectivePage(0, 5))->toBe(1)
        ->and(SectionPaginationHelper::effectivePage(-3, 5))->toBe(1)
        ->and(SectionPaginationHelper::effectivePage(3, 5))->toBe(3)
        ->and(SectionPaginationHelper::effectivePage(7, 5))->toBe(5);
});

it('calculates row offset correctly', function (): void {
    expect(SectionPaginationHelper::rowOffset(1, 10))->toBe(0)
        ->and(SectionPaginationHelper::rowOffset(2, 10))->toBe(10)
        ->and(SectionPaginationHelper::rowOffset(3, 10))->toBe(20);
});

it('clamps page based on total and per page', function (): void {
    expect(SectionPaginationHelper::clampPage(-1, 25, 10))->toBe(1)
        ->and(SectionPaginationHelper::clampPage(2, 25, 10))->toBe(2)
        ->and(SectionPaginationHelper::clampPage(5, 25, 10))->toBe(3);
});
