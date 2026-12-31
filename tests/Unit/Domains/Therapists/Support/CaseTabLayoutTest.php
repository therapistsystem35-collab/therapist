<?php

declare(strict_types=1);

use App\Domains\Therapists\Support\CaseTabLayout;

it('reads no hidden tabs from empty or malformed preferences', function (?array $preferences): void {
    expect(CaseTabLayout::hidden($preferences))->toBe([]);
})->with([
    'null' => [null],
    'empty' => [[]],
    'no case_tabs' => [['other' => true]],
    'case_tabs not an array' => [['case_tabs' => 'icf']],
    'hidden not an array' => [['case_tabs' => ['hidden' => 'icf']]],
]);

it('keeps only known hideable tabs, once each, in tab order', function (): void {
    expect(CaseTabLayout::hidden(['case_tabs' => ['hidden' => ['files', 'overview', 'exam', 'icf', 'files', 3]]]))
        ->toBe(['icf', 'files']);
});

it('replaces the hidden tabs and keeps every other preference', function (): void {
    expect(CaseTabLayout::withHidden(['theme' => 'dark', 'case_tabs' => ['hidden' => ['icf'], 'order' => ['x']]], ['files', 'sessions']))
        ->toBe(['theme' => 'dark', 'case_tabs' => ['hidden' => ['sessions', 'files'], 'order' => ['x']]]);

    expect(CaseTabLayout::withHidden(null, []))->toBe(['case_tabs' => ['hidden' => []]]);
});
