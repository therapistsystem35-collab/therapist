<?php

declare(strict_types=1);

use App\Domains\Users\Support\PersonNameRules;

it('allows names that start with a letter and include digits later', function (): void {
    expect(preg_match(PersonNameRules::PATTERN, 'John'))->toBe(1)
        ->and(preg_match(PersonNameRules::PATTERN, 'John2'))->toBe(1)
        ->and(preg_match(PersonNameRules::PATTERN, 'Jo2hn'))->toBe(1)
        ->and(preg_match(PersonNameRules::PATTERN, "O'Brien"))->toBe(1)
        ->and(preg_match(PersonNameRules::PATTERN, 'Anne-Marie'))->toBe(1)
        ->and(preg_match(PersonNameRules::PATTERN, 'Jean Luc'))->toBe(1);
});

it('rejects names that start with a digit or contain invalid characters', function (): void {
    expect(preg_match(PersonNameRules::PATTERN, '2John'))->toBe(0)
        ->and(preg_match(PersonNameRules::PATTERN, '123'))->toBe(0)
        ->and(preg_match(PersonNameRules::PATTERN, 'Bad<script>'))->toBe(0)
        ->and(preg_match(PersonNameRules::PATTERN, ''))->toBe(0);
});
