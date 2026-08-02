<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\CapCopilotHistory;

it('keeps only the last N history messages and truncates long text', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'one'],
        ['role' => 'assistant', 'text' => 'two'],
        ['role' => 'user', 'text' => 'three'],
        ['role' => 'assistant', 'text' => 'four'],
        ['role' => 'user', 'text' => 'this is a very long fifth message'],
        ['role' => 'assistant', 'text' => 'six'],
    ];

    $capped = CapCopilotHistory::cap($history, maxMessages: 4, maxCharsPerMessage: 20);

    expect($capped)->toHaveCount(4)
        ->and($capped[0]['text'])->toBe('three')
        ->and($capped[2]['text'])->toBe('this is a very long…')
        ->and($capped[3]['text'])->toBe('six');
});

it('returns empty when max history messages is zero', function (): void {
    expect(CapCopilotHistory::cap([
        ['role' => 'user', 'text' => 'hi'],
    ], maxMessages: 0))->toBe([]);
});
