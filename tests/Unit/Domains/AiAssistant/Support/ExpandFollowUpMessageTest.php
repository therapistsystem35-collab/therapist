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
