<?php

declare(strict_types=1);

namespace App\Core\Health\Listeners;

use App\Core\Bootstrap\AssertProductionInfraConfiguration;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

final class CheckDependencyHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        if (app()->environment(['production', 'staging'])) {
            app(AssertProductionInfraConfiguration::class)(app());
        }

        $this->checkDatabase();
        $this->checkRedis();
    }

    private function checkDatabase(): void
    {
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            Log::error('Health check failed: database unreachable', [
                'exception' => $e,
            ]);

            throw new RuntimeException('Database unreachable');
        }
    }

    private function checkRedis(): void
    {
        if (! $this->mustReachRedis()) {
            return;
        }

        try {
            $response = Redis::connection()->ping();

            if ($response === false || $response === null) {
                throw new RuntimeException('Redis ping returned invalid response');
            }
        } catch (\Throwable $e) {
            Log::error('Health check failed: redis unreachable', [
                'exception' => $e,
            ]);

            throw new RuntimeException('Redis unreachable');
        }
    }

    private function mustReachRedis(): bool
    {
        if (app()->environment(['production', 'staging'])) {
            return true;
        }

        return config('cache.default') === 'redis'
            || config('session.driver') === 'redis'
            || config('queue.default') === 'redis';
    }
}
