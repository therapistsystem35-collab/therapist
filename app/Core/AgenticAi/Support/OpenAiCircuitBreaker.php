<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Support;

use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Fail-fast guard for OpenAI Responses calls: opens after consecutive failures,
 * caps in-flight worker concurrency, and recovers after a cool-down.
 */
final class OpenAiCircuitBreaker
{
    private const string FAILURES_KEY = 'openai:circuit:failures';

    private const string OPEN_UNTIL_KEY = 'openai:circuit:open_until';

    private const string INFLIGHT_KEY = 'openai:circuit:inflight';

    private const int FAILURE_THRESHOLD = 5;

    private const int OPEN_SECONDS = 60;

    private const int MAX_INFLIGHT = 3;

    private const int COUNTER_TTL_SECONDS = 300;

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(callable $callback): mixed
    {
        $openUntil = (int) Cache::get(self::OPEN_UNTIL_KEY, 0);

        if ($openUntil > time()) {
            throw new CaseAgentBriefCannotGenerateException(
                'The case brief service is temporarily unavailable. Try again shortly.',
            );
        }

        $inflight = (int) Cache::increment(self::INFLIGHT_KEY);

        if ($inflight === 1) {
            Cache::put(self::INFLIGHT_KEY, 1, self::COUNTER_TTL_SECONDS);
        }

        if ($inflight > self::MAX_INFLIGHT) {
            Cache::decrement(self::INFLIGHT_KEY);

            throw new CaseAgentBriefCannotGenerateException(
                'The case brief service is busy. Try again shortly.',
            );
        }

        try {
            $result = $callback();
            $this->recordSuccess();

            return $result;
        } catch (Throwable $exception) {
            $this->recordFailure();

            throw $exception;
        } finally {
            $remaining = (int) Cache::decrement(self::INFLIGHT_KEY);

            if ($remaining < 0) {
                Cache::forget(self::INFLIGHT_KEY);
            }
        }
    }

    private function recordSuccess(): void
    {
        Cache::forget(self::FAILURES_KEY);
        Cache::forget(self::OPEN_UNTIL_KEY);
    }

    private function recordFailure(): void
    {
        $failures = (int) Cache::increment(self::FAILURES_KEY);

        if ($failures === 1) {
            Cache::put(self::FAILURES_KEY, 1, self::COUNTER_TTL_SECONDS);
        }

        if ($failures >= self::FAILURE_THRESHOLD) {
            Cache::put(self::OPEN_UNTIL_KEY, time() + self::OPEN_SECONDS, self::OPEN_SECONDS + 5);
            Cache::forget(self::FAILURES_KEY);
        }
    }
}
