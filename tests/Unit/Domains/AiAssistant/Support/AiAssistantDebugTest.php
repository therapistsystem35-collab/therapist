<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\AiAssistantDebug;

it('is disabled by default', function (): void {
    config(['ai-assistant.debug' => false]);

    expect(AiAssistantDebug::enabled())->toBeFalse();
});

it('logs steps when enabled and tracks elapsed time', function (): void {
    config(['ai-assistant.debug' => true]);

    $trace = AiAssistantDebug::beginTurn();

    AiAssistantDebug::step('test.step', ['hello' => 'world']);

    expect($trace)->not->toBeEmpty()
        ->and(AiAssistantDebug::traceId())->toBe($trace)
        ->and(AiAssistantDebug::elapsedMs())->toBeGreaterThanOrEqual(0);

    AiAssistantDebug::endTurn();

    expect(AiAssistantDebug::traceId())->toBeNull();
});
