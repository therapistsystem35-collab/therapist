<?php

declare(strict_types=1);

namespace App\Core\Render\Support;

use App\Core\Render\Exceptions\RendererUnavailableException;
use Illuminate\Support\Facades\Cache;

/**
 * Fail-fast guard for renderer calls (same shape as OpenAiCircuitBreaker): opens after
 * consecutive availability failures, caps in-flight calls, and recovers after a cool-down.
 * Only RendererUnavailableException counts as a failure; a 422 or 404 is the caller's bug.
 */
final class RendererCircuitBreaker
{
    private const string FAILURES_KEY = 'renderer:circuit:failures';

    private const string OPEN_UNTIL_KEY = 'renderer:circuit:open_until';

    private const string INFLIGHT_KEY = 'renderer:circuit:inflight';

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
            throw new RendererUnavailableException('The renderer circuit is open after repeated failures. Try again shortly.');
        }

        $inflight = (int) Cache::increment(self::INFLIGHT_KEY);

        if ($inflight === 1) {
            Cache::put(self::INFLIGHT_KEY, 1, self::COUNTER_TTL_SECONDS);
        }

        if ($inflight > (int) config('renderer.max_inflight', 8)) {
            Cache::decrement(self::INFLIGHT_KEY);

            throw new RendererUnavailableException('The renderer is busy. Try again shortly.');
        }

        try {
            $result = $callback();
            $this->recordSuccess();

            return $result;
        } catch (RendererUnavailableException $exception) {
            $this->recordFailure();

            throw $exception;
        } finally {
            $remaining = (int) Cache::decrement(self::INFLIGHT_KEY);

            if ($remaining < 0) {
                Cache::forget(self::INFLIGHT_KEY);
            }
        }
    }

    public function isOpen(): bool
    {
        return (int) Cache::get(self::OPEN_UNTIL_KEY, 0) > time();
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

        if ($failures >= (int) config('renderer.circuit.failure_threshold', 5)) {
            $openSeconds = (int) config('renderer.circuit.open_seconds', 30);
            Cache::put(self::OPEN_UNTIL_KEY, time() + $openSeconds, $openSeconds + 5);
            Cache::forget(self::FAILURES_KEY);
        }
    }
}
