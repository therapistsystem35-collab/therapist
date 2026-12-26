<?php

declare(strict_types=1);

use App\Domains\Injuries\Enums\CaseSeverity;

it('reads stored severities whatever their case or spacing', function (?string $stored, ?CaseSeverity $expected): void {
    expect(CaseSeverity::tryFromLoose($stored))->toBe($expected);
})->with([
    'lower' => ['mild', CaseSeverity::Mild],
    'title case' => ['Severe', CaseSeverity::Severe],
    'upper with spaces' => ['  MODERATE ', CaseSeverity::Moderate],
    'unknown' => ['extreme', null],
    'empty' => ['', null],
    'null' => [null, null],
]);

it('labels each severity and keeps the stored values', function (): void {
    expect(CaseSeverity::Mild->label())->toBe('Mild')
        ->and(CaseSeverity::Moderate->label())->toBe('Moderate')
        ->and(CaseSeverity::Severe->label())->toBe('Severe')
        ->and(CaseSeverity::values())->toBe(['mild', 'moderate', 'severe']);
});
