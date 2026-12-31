<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\ExceptionHandling\SystemErrorReporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * One Redis holds the queue, the cache and the sessions under a maxmemory cap with volatile-lru
 * (docker-compose.prod.yml). Near the cap Redis evicts keys that expire first, which logs people
 * out, and a full queue then fails writes. This warns the admin (system errors) before that, at
 * most once an hour.
 */
final class CheckRedisMemoryCommand extends Command
{
    public const float WARN_RATIO = 0.8;

    public const string ALERT_KEY = 'redis-memory-alert';

    protected $signature = 'theralink:check-redis-memory';

    protected $description = 'Warn the admin when Redis memory use passes 80% of its maxmemory cap';

    public function handle(): int
    {
        try {
            $memory = $this->memoryInfo();
        } catch (Throwable $exception) {
            $this->warn('Could not read Redis memory: '.$exception::class);

            return self::SUCCESS;
        }

        $used = (int) ($memory['used_memory'] ?? 0);
        $max = (int) ($memory['maxmemory'] ?? 0);

        if ($max <= 0) {
            $this->info('Redis has no maxmemory cap; nothing to check.');

            return self::SUCCESS;
        }

        $ratio = $used / $max;
        $percent = (int) round($ratio * 100);

        if ($ratio < self::WARN_RATIO) {
            $this->info("Redis memory at {$percent}% of maxmemory.");

            return self::SUCCESS;
        }

        if (Cache::add(self::ALERT_KEY, true, now()->addHour())) {
            SystemErrorReporter::report('redis.memory_high', 'warning', [
                'used_memory' => $used,
                'maxmemory' => $max,
                'percent' => $percent,
                'policy' => (string) ($memory['maxmemory_policy'] ?? ''),
            ]);
        }

        $this->warn("Redis memory at {$percent}% of maxmemory.");

        return self::SUCCESS;
    }

    /**
     * phpredis returns the INFO fields flat; predis nests them under the section name.
     *
     * @return array<string, mixed>
     */
    private function memoryInfo(): array
    {
        $info = Redis::connection()->info('memory');

        if (! is_array($info)) {
            return [];
        }

        $section = $info['Memory'] ?? $info['memory'] ?? null;

        return is_array($section) ? $section : $info;
    }
}
