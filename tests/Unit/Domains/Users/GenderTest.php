<?php

declare(strict_types=1);

use App\Domains\Users\Enums\Gender;

it('reads stored genders whatever their case or spacing', function (?string $stored, ?Gender $expected): void {
    expect(Gender::tryFromLoose($stored))->toBe($expected);
})->with([
    'lower' => ['male', Gender::Male],
    'title case' => ['Female', Gender::Female],
    'upper with spaces' => [' MALE ', Gender::Male],
    'unknown' => ['other', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

it('labels each gender for display', function (): void {
    expect(Gender::Male->label())->toBe('Male')
        ->and(Gender::Female->label())->toBe('Female')
        ->and(Gender::values())->toBe(['male', 'female']);
});
