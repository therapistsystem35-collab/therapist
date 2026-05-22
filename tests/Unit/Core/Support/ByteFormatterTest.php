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
