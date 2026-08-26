<?php

declare(strict_types=1);

use App\Domains\Users\Support\NameCasing;

it('capitalizes the first Latin letter after approved word boundaries', function (): void {
    expect(NameCasing::format('jane'))->toBe('Jane')
        ->and(NameCasing::format('MARY jane'))->toBe('MARY Jane')
        ->and(NameCasing::format("o'brien"))->toBe("O'Brien")
        ->and(NameCasing::format('abdul-rahman'))->toBe('Abdul-Rahman');
});

it('preserves existing internal casing and non-Latin names', function (): void {
    expect(NameCasing::format('McDonald'))->toBe('McDonald')
        ->and(NameCasing::format("O'Brien"))->toBe("O'Brien")
        ->and(NameCasing::format('AbdulRahman'))->toBe('AbdulRahman')
        ->and(NameCasing::format('أحمد'))->toBe('أحمد')
        ->and(NameCasing::format(null))->toBeNull();
});
