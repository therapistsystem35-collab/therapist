<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\PlatformMoney;

it('formats platform amounts the same way on every billing screen', function (mixed $amount, ?string $currency, string $expected): void {
    expect(PlatformMoney::format($amount, $currency))->toBe($expected);
})->with([
    'whole' => [50.0, null, '$50'],
    'cents' => [49.5, null, '$49.50'],
    'thousands' => [1250, null, '$1,250'],
    'decimal string' => ['50.00', 'USD', '$50 USD'],
    'rounds to whole' => [49.999, 'usd', '$50 USD'],
    'blank currency' => [12.3, ' ', '$12.30'],
    'null amount' => [null, null, '$0'],
]);
