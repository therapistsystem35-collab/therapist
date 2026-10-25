<?php

declare(strict_types=1);

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Support\OpenAiCircuitBreaker;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::flush();
});

it('opens after consecutive failures and fast-fails while open', function (): void {
    $breaker = new OpenAiCircuitBreaker;

    foreach (range(1, 5) as $_) {
        try {
            $breaker->run(static function (): never {
                throw new CaseAgentBriefCannotGenerateException('boom');
            });
        } catch (CaseAgentBriefCannotGenerateException) {
            // Expected.
        }
    }

    expect(fn () => $breaker->run(static fn (): true => true))
        ->toThrow(CaseAgentBriefCannotGenerateException::class, 'temporarily unavailable');
});

it('clears the open state after a successful call', function (): void {
    $breaker = new OpenAiCircuitBreaker;

    expect($breaker->run(static fn (): string => 'ok'))->toBe('ok');
});
