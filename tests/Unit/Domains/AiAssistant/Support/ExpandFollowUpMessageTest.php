<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\ExpandFollowUpMessage;

it('expands yes using the last assistant offer', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'can you get me patient details with file nb P-0001?'],
        ['role' => 'assistant', 'text' => "Name: Ali\nStatus: Active\n\nWould you like to see their appointment history?"],
    ];

    expect(ExpandFollowUpMessage::expand('yes', $history))
        ->toBe('Yes — please see their appointment history');
});

it('leaves normal questions unchanged', function (): void {
    expect(ExpandFollowUpMessage::expand('How many patients?', [
        ['role' => 'assistant', 'text' => 'Would you like a summary?'],
    ]))->toBe('How many patients?');
});

it('detects short affirmations', function (string $message): void {
    expect(ExpandFollowUpMessage::isAffirmation($message))->toBeTrue();
})->with(['yes', 'Yes!', 'sure', 'ok', 'go ahead', 'yes please']);

it('expands referential follow-ups with prior chat context', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'can you mention me all patients name i have?'],
        ['role' => 'assistant', 'text' => "Patients:\n- Ali (P-0001)"],
    ];

    $expanded = ExpandFollowUpMessage::expand('tell me what is his name', $history);

    expect($expanded)
        ->toContain('Current question: tell me what is his name')
        ->toContain('User: can you mention me all patients name i have?')
        ->toContain('Assistant: Patients:')
        ->toContain('Resolve pronouns and references');
});

it('detects referential follow-ups', function (string $message): void {
    expect(ExpandFollowUpMessage::isReferential($message))->toBeTrue();
})->with([
    'tell me what is his name',
    'what about that appointment?',
    'which one?',
    'what is it?',
]);

it('expands would-you-like offers without requiring "to"', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'what cases patient P-0001 have?'],
        ['role' => 'assistant', 'text' => "Case: fewa\nStatus: active\n\nWould you like more details on this case?"],
    ];

    expect(ExpandFollowUpMessage::expand('yes', $history))
        ->toBe('Yes — please more details on this case');
});

it('routes affirmations on the last user ask, not assistant body text', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'what cases patient P-0001 have?'],
        ['role' => 'assistant', 'text' => "Case: fewa\nBody Area: Neck\nWould you like more details on this case?"],
    ];

    expect(ExpandFollowUpMessage::routingSubject('yes', $history))
        ->toBe('what cases patient P-0001 have?');
});

it('routes referential follow-ups on the original short question', function (): void {
    $history = [
        ['role' => 'user', 'text' => 'How many open cases do I have?'],
        ['role' => 'assistant', 'text' => 'You have 1 open cases.'],
    ];

    expect(ExpandFollowUpMessage::routingSubject('what is its diagnose?', $history))
        ->toBe('what is its diagnose?');
});
