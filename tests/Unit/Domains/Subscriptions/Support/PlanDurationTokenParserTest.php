<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Support\PlanDurationTokenParser;

it('parses plain month tokens', function (): void {
    $parsed = PlanDurationTokenParser::parse('12');

    expect($parsed->durationMonths)->toBe(12)
        ->and($parsed->durationDays)->toBeNull()
        ->and($parsed->customDurationMonths)->toBeNull()
        ->and($parsed->isEmpty())->toBeFalse();
});

it('parses day tokens', function (): void {
    $parsed = PlanDurationTokenParser::parse('d:3');

    expect($parsed->durationDays)->toBe(3)
        ->and($parsed->durationMonths)->toBeNull()
        ->and($parsed->customDurationMonths)->toBeNull();
});

it('parses custom month tokens', function (): void {
    $parsed = PlanDurationTokenParser::parse('c:6');

    expect($parsed->customDurationMonths)->toBe(6)
        ->and($parsed->durationMonths)->toBeNull()
        ->and($parsed->durationDays)->toBeNull();
});

it('treats blank as empty', function (): void {
    expect(PlanDurationTokenParser::parse('')->isEmpty())->toBeTrue()
        ->and(PlanDurationTokenParser::parse('  ')->isEmpty())->toBeTrue();
});
