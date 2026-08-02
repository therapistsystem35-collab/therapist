<?php

declare(strict_types=1);

use App\Domains\AiAssistant\Support\AiAssistantDebug;
use Illuminate\Support\Facades\Log;

it('is disabled by default', function (): void {
    config(['ai-assistant.debug' => false]);

    expect(AiAssistantDebug::enabled())->toBeFalse();
});

it('logs allowlisted steps when enabled and tracks elapsed time', function (): void {
    config(['ai-assistant.debug' => true]);

    Log::shouldReceive('channel')
        ->once()
        ->with('ai_assistant')
        ->andReturnSelf();
    Log::shouldReceive('debug')
        ->once()
        ->withArgs(function (string $message): bool {
            return str_contains($message, '▶ Message')
                && str_contains($message, 'prompt: hello');
        });

    $trace = AiAssistantDebug::beginTurn();

    AiAssistantDebug::step('widget.send.start', [
        'prompt' => 'hello',
        'patient_mode' => false,
        'page' => '',
        'history_count' => 0,
    ]);

    // Noisy steps must be dropped.
    AiAssistantDebug::step('openrouter.http.start', ['phase' => 'route']);
    AiAssistantDebug::step('llm.failover.try', ['provider' => 'openrouter']);

    expect($trace)->not->toBeEmpty()
        ->and(AiAssistantDebug::traceId())->toBe($trace)
        ->and(AiAssistantDebug::elapsedMs())->toBeGreaterThanOrEqual(0);

    AiAssistantDebug::endTurn();

    expect(AiAssistantDebug::traceId())->toBeNull();
});

it('logs provider http errors with a short hint', function (): void {
    config(['ai-assistant.debug' => true]);

    Log::shouldReceive('channel')->once()->with('ai_assistant')->andReturnSelf();
    Log::shouldReceive('debug')
        ->once()
        ->withArgs(function (string $message): bool {
            return str_contains($message, '❌ HTTP error')
                && str_contains($message, 'openrouter')
                && str_contains($message, 'HTTP 429')
                && str_contains($message, 'Rate limit exceeded');
        });

    AiAssistantDebug::beginTurn();
    AiAssistantDebug::step('openrouter.http.error', [
        'phase' => 'route',
        'http_status' => 429,
        'body' => '{"error":{"message":"Rate limit exceeded: free-models-per-day"}}',
    ]);
    AiAssistantDebug::endTurn();
});
