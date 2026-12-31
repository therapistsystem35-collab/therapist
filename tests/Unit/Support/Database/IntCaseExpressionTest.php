<?php

declare(strict_types=1);

use App\Support\Database\IntCaseExpression;

it('writes one WHEN per key in the given order', function (): void {
    expect(IntCaseExpression::sql('id', [12 => 1, 7 => 2, 30 => 3]))
        ->toBe('CASE id WHEN 12 THEN 1 WHEN 7 THEN 2 WHEN 30 THEN 3 END');
});

it('refuses an empty map, which would write NULL to every row', function (): void {
    expect(fn () => IntCaseExpression::sql('id', []))->toThrow(InvalidArgumentException::class);
});
