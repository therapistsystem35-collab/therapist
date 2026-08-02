<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseSystemPrompt;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;

it('exposes a frozen database prompt version', function (): void {
    expect(DatabaseSystemPrompt::VERSION)->toBe('database-prompt-v4');
});

it('includes G1 behavior rules in the database system prompt', function (): void {
    $text = DatabaseSystemPrompt::text();

    expect($text)
        ->toContain('Prompt-Version: database-prompt-v4')
        ->toContain('never invent')
        ->toContain('no matching records')
        ->toContain("I couldn't find that in your records")
        ->toContain('ask which')
        ->toContain('refuse mutations')
        ->toContain('exerciseCount')
        ->toContain('getSubscription')
        ->toContain('getIncomeSummary')
        ->toContain('practice records only')
        ->and(strlen($text))->toBeLessThan(2000);
});

it('keeps gemini tool declarations free of schema leakage phrases', function (): void {
    /** @var DatabaseToolRegistry $registry */
    $registry = app(DatabaseToolRegistry::class);
    $blob = json_encode($registry->geminiToolDeclarations(), JSON_THROW_ON_ERROR);

    expect($blob)
        ->not->toContain('patients.id')
        ->not->toContain('WHERE')
        ->not->toContain(' table ')
        ->not->toContain('injury/case')
        ->not->toContain('Workout session');
});
