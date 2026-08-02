<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\AiAssistantToolLabels;
use App\Domains\AiAssistant\Support\AiAssistantToolProgress;

it('maps known tools to therapist-facing labels', function (): void {
    expect(AiAssistantToolLabels::for('patientCount'))->toBe('Counting your patients…')
        ->and(AiAssistantToolLabels::for('getDiagnosis'))->toBe('Checking diagnosis…')
        ->and(AiAssistantToolLabels::for('searchPatients'))->toBe('Searching patients…');
});

it('falls back for unknown tools without leaking the name', function (): void {
    expect(AiAssistantToolLabels::for('secretInternalTool'))->toBe('Looking up records…')
        ->and(AiAssistantToolLabels::for('secretInternalTool'))->not->toContain('secretInternalTool');
});

it('replaces the previous status when a new checkpoint is emitted', function (): void {
    $progress = new AiAssistantToolProgress;
    $html = '';

    $progress->listen(function (string $chunk) use (&$html): void {
        $html = $chunk;
    });

    $progress->checkpoint('Understanding your question…');
    expect($html)->toContain('Understanding your question…');

    $progress->checkpoint('Deciding how to help…');
    expect($html)->toContain('Deciding how to help…')
        ->and($html)->not->toContain('Understanding your question…');
});

it('maps toolStarted into a therapist-facing status line', function (): void {
    $progress = new AiAssistantToolProgress;
    $html = '';

    $progress->listen(function (string $chunk) use (&$html): void {
        $html = $chunk;
    });

    $progress->toolStarted('patientCount');

    expect($html)->toContain('Counting your patients…')
        ->and($html)->not->toContain('patientCount');
});

it('is a no-op when no listener is registered', function (): void {
    $progress = new AiAssistantToolProgress;

    $progress->toolStarted('patientCount');
    $progress->checkpoint('Understanding your question…');

    expect(true)->toBeTrue();
});

it('stops invoking after clear', function (): void {
    $progress = new AiAssistantToolProgress;
    $calls = 0;

    $progress->listen(function () use (&$calls): void {
        $calls++;
    });

    $progress->checkpoint('Understanding your question…');
    $progress->clear();
    $progress->toolStarted('getDiagnosis');

    expect($calls)->toBe(1);
});
