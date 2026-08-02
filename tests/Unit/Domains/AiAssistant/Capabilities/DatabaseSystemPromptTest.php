<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Capabilities\Database\DatabaseSystemPrompt;
use App\Domains\AiAssistant\Capabilities\Database\DatabaseToolRegistry;

it('exposes a frozen database prompt version', function (): void {
    expect(DatabaseSystemPrompt::VERSION)->toBe('database-prompt-v1');
});

it('includes G1 behavior rules in the database system prompt', function (): void {
    $text = DatabaseSystemPrompt::text();

    expect($text)
        ->toContain('Prompt-Version: database-prompt-v1')
        ->toContain('Never invent')
        ->toContain('no matching records')
        ->toContain("I couldn't find that in your records")
        ->toContain('ask which one')
        ->toContain('clarifying question')
        ->toContain('Never create, update, delete')
        ->toContain('TheraLink records');
});

it('includes eight few-shot user to tool examples', function (): void {
    $text = DatabaseSystemPrompt::text();

    expect($text)
        ->toContain('→ tool: patientCount')
        ->toContain('→ tool: searchPatients')
        ->toContain('→ tool: getDiagnosis')
        ->toContain('→ tool: getTodayAppointments')
        ->toContain('→ tool: getUpcomingAppointments')
        ->toContain('→ tool: attendanceRate')
        ->toContain('→ tool: getProgressSummary')
        ->toContain('→ refuse');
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
