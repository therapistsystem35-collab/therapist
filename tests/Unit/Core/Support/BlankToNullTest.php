<?php

declare(strict_types=1);

use App\Core\Support\BlankToNull;

it('trims optional text and turns blank or non-scalar values into null', function (mixed $value, ?string $expected): void {
    expect(BlankToNull::string($value))->toBe($expected);
})->with([
    [null, null],
    ['', null],
    ['   ', null],
    ['  knee  ', 'knee'],
    [12, '12'],
    [['a'], null],
]);

it('nulls only the listed keys that hold an empty string', function (): void {
    expect(BlankToNull::keys(['a' => '', 'b' => ' ', 'c' => '', 'd' => 'x'], ['a', 'b', 'd', 'missing']))
        ->toBe(['a' => null, 'b' => ' ', 'c' => '', 'd' => 'x']);
});

it('reads a whole number, with null and empty as null', function (mixed $value, ?int $expected): void {
    expect(BlankToNull::int($value))->toBe($expected);
})->with([
    [null, null],
    ['', null],
    ['0', 0],
    ['7', 7],
]);
