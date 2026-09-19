<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

final class DailyBriefingSeenStore
{
    public function __construct(
        private readonly ?string $cacheStore = null,
    ) {}

    public function hasSeenToday(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return Cache::store($this->storeName())->has($this->key($userId));
    }

    public function markSeenToday(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $ttlSeconds = $this->secondsUntilEndOfDay();

        Cache::store($this->storeName())->put($this->key($userId), 1, $ttlSeconds);
    }

    public function forget(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        Cache::store($this->storeName())->forget($this->key($userId));
    }

    private function storeName(): string
    {
        // Prefer explicit store (tests); otherwise follow CACHE_STORE (array in CI/tests, redis in app).
        return $this->cacheStore ?? (string) config('cache.default', 'array');
    }

    private function key(int $userId): string
    {
        $date = Carbon::now(config('app.timezone'))->toDateString();

        return 'physio:daily_briefing:seen:'.$userId.':'.$date;
    }

    private function secondsUntilEndOfDay(): int
    {
        $now = Carbon::now(config('app.timezone'));
        $endOfDay = $now->copy()->endOfDay();
        $seconds = $endOfDay->getTimestamp() - $now->getTimestamp();

        return max(1, $seconds);
    }
}
