<?php

declare(strict_types=1);

use App\Core\Analytics\Support\HeatLevel;

it('gives 0 to empty cells and 1..5 to the rest on a linear scale of the busiest', function (): void {
    expect(HeatLevel::of(0, 10))->toBe(0)
        ->and(HeatLevel::of(-3, 10))->toBe(0)
        ->and(HeatLevel::of(5, 0))->toBe(0)
        ->and(HeatLevel::of(1, 100))->toBe(1)
        ->and(HeatLevel::of(50, 100))->toBe(3)
        ->and(HeatLevel::of(81, 100))->toBe(5)
        ->and(HeatLevel::of(100, 100))->toBe(5);
});
