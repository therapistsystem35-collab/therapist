<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentContextDiffService;

it('ignores identical leaves and empty-to-empty', function (): void {
    $diff = app(CaseAgentContextDiffService::class)->diff(
        ['case' => ['title' => 'Knee'], 'note' => null],
        ['case' => ['title' => 'Knee'], 'note' => ''],
    );

    expect($diff)->toBe([]);
});

it('marks added changed and removed paths', function (): void {
    $changes = app(CaseAgentContextDiffService::class)->diff(
        [
            'sessions' => [
                ['pain' => 4],
            ],
            'case' => ['title' => 'Knee'],
        ],
        [
            'sessions' => [
                ['pain' => 2],
                ['pain' => 1],
            ],
        ],
    );

    $byPath = collect($changes)->keyBy('path');

    expect($byPath['sessions[0].pain']->kind)->toBe('changed')
        ->and($byPath['sessions[0].pain']->before)->toBe('4')
        ->and($byPath['sessions[0].pain']->after)->toBe('2')
        ->and($byPath['sessions[1].pain']->kind)->toBe('added')
        ->and($byPath['case.title']->kind)->toBe('removed')
        ->and($byPath['sessions[0].pain']->group)->toBe('Sessions');
});
