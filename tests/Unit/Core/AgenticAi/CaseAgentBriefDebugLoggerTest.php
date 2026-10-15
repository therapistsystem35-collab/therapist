<?php

declare(strict_types=1);

use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use App\Core\Logging\TapOpenAiPlainLogChannel;
use App\Core\Logging\TapRedactingLogChannel;
use Illuminate\Support\Facades\Log;

it('writes separated openai debug blocks when enabled', function (): void {
    $path = storage_path('logs/openai-pest.log');

    if (is_file($path)) {
        unlink($path);
    }

    config([
        'services.openai.log_enabled' => true,
        'logging.channels.openai' => [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
            'tap' => [
                TapOpenAiPlainLogChannel::class,
                TapRedactingLogChannel::class,
            ],
        ],
    ]);
    Log::forgetChannel('openai');

    app(CaseAgentBriefDebugLogger::class)->event('queued', [
        'brief' => 3,
        'case' => 12,
    ], "sk-proj-secretvalue\nBearer abc123");

    expect(is_file($path))->toBeTrue();

    $contents = (string) file_get_contents($path);

    expect($contents)
        ->toContain(str_repeat('=', 76))
        ->toContain(str_repeat('-', 76))
        ->toContain('CASE AGENT BRIEF')
        ->toContain('event           : queued')
        ->toContain('brief           : 3')
        ->toContain('case            : 12')
        ->toContain('sk-***')
        ->toContain('Bearer ***')
        ->not->toContain('sk-proj-secretvalue')
        ->not->toContain('Bearer abc123');

    unlink($path);
});

it('does not write the prompt or the reply when openai debug logs are enabled', function (): void {
    $path = storage_path('logs/openai-pest-redacted.log');

    if (is_file($path)) {
        unlink($path);
    }

    config([
        'services.openai.log_enabled' => true,
        'logging.channels.openai' => [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
            'tap' => [
                TapOpenAiPlainLogChannel::class,
                TapRedactingLogChannel::class,
            ],
        ],
    ]);
    Log::forgetChannel('openai');

    $logger = app(CaseAgentBriefDebugLogger::class);
    $logger->openaiRequest('request_2', 'gpt-test', [
        ['role' => 'user', 'content' => 'Left knee hurts on stairs and the patient cannot squat.'],
    ], null);
    $logger->openaiResponse('request_2', 200, 12, 'Do now: keep the knee quiet this week.');

    $contents = (string) file_get_contents($path);

    expect($contents)
        ->toContain('content_chars')
        ->toContain('preview_chars')
        ->not->toContain('Left knee hurts on stairs')
        ->not->toContain('keep the knee quiet this week');

    unlink($path);
});

it('stays silent when openai debug logs are disabled', function (): void {
    $path = storage_path('logs/openai-pest-disabled.log');

    if (is_file($path)) {
        unlink($path);
    }

    config([
        'services.openai.log_enabled' => false,
        'logging.channels.openai' => [
            'driver' => 'single',
            'path' => $path,
            'level' => 'debug',
        ],
    ]);
    Log::forgetChannel('openai');

    app(CaseAgentBriefDebugLogger::class)->event('queued', ['brief' => 1]);

    expect(is_file($path))->toBeFalse();
});

it('keeps openai logs on their own file channel', function (): void {
    expect(config('logging.channels.openai.path'))->toBe(storage_path('logs/openai.log'))
        ->and(config('logging.channels.openai.driver'))->toBe('daily')
        ->and(config('logging.channels.stack.channels'))->not->toContain('openai');
});
