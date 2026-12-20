<?php

declare(strict_types=1);

use App\Core\Support\ByteFormatter;

it('formats bytes with two decimal precision', function (int $bytes, string $expected): void {
    expect(ByteFormatter::format($bytes))->toBe($expected);
})->with([
    [0, '0 B'],
    [512, '512 B'],
    [1024, '1.00 KB'],
    [106086, '103.60 KB'],
    [2516582, '2.40 MB'],
    [1073741824, '1.00 GB'],
]);

it('formats compact byte sizes for storage displays', function (int $bytes, string $expected): void {
    expect(ByteFormatter::compact($bytes))->toBe($expected);
})->with([
    [-1, '0 B'],
    [0, '0 B'],
    [512, '512 B'],
    [1024, '1.0 KB'],
    [1048576, '1.0 MB'],
    [1572864, '1.5 MB'],
    [1073741824, '1.0 GB'],
]);
