<?php

declare(strict_types=1);

use App\Domains\Injuries\Enums\CaseStatus;

it('counts on hold as open: only closed is not', function (): void {
    expect(CaseStatus::openValues())->toBe(['active', 'on_hold'])
        ->and(CaseStatus::values())->toBe(['active', 'on_hold', 'closed']);
});

it('labels and tones a stored status, humanizing a value outside the enum', function (?string $stored, string $label, string $tone): void {
    expect(CaseStatus::labelFor($stored))->toBe($label)
        ->and(CaseStatus::toneFor($stored))->toBe($tone);
})->with([
    'active' => ['active', 'Active', 'success'],
    'on hold' => ['on_hold', 'On hold', 'warning'],
    'closed' => ['closed', 'Closed', 'neutral'],
    'legacy value' => ['in_review', 'In review', 'neutral'],
    'null' => [null, '', 'neutral'],
]);

it('sorts active, then on hold, then closed', function (): void {
    expect(array_map(static fn (CaseStatus $status): int => $status->sortOrder(), CaseStatus::cases()))->toBe([0, 1, 2]);
});
