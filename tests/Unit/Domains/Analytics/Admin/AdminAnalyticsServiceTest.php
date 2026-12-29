<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsSectionCache;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

it('uses a versioned section cache key that includes every filter', function (): void {
    $service = app(AdminAnalyticsService::class);
    $cache = app(AdminAnalyticsSectionCache::class);
    $plan = aaPlan();
    [$therapist] = aaTherapist();

    $base = $service->buildFilter('30_days');
    $baseKey = $cache->key('kpi_primary', $base);
    $changed = [
        $service->buildFilter('7_days'),
        $service->buildFilter('30_days', compare: false),
        $service->buildFilter('30_days', planId: $plan->id),
        $service->buildFilter('30_days', therapistId: $therapist->id),
    ];

    expect($service->cacheTtl('kpi_primary', $base))->toBe([120, 600])
        ->and($baseKey)->toStartWith('admin-analytics:v'.$cache->version().':kpi_primary:')
        ->and($cache->key('growth', $base))->not->toBe($baseKey);

    foreach ($changed as $filter) {
        expect($cache->key('kpi_primary', $filter))->not->toBe($baseKey);
    }
});

it('caches each section with the configured store and serves the second call from cache', function (): void {
    Cache::flush();
    $service = app(AdminAnalyticsService::class);
    $period = $service->buildFilter('30_days');

    DB::enableQueryLog();
    $service->section('sessions', $period);
    $first = count(DB::getQueryLog());
    DB::flushQueryLog();
    $service->section('sessions', $period);
    $second = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($first)->toBeGreaterThan(0)->and($second)->toBe(0);
});

it('rejects unknown sections', function (): void {
    $service = app(AdminAnalyticsService::class);

    expect(fn () => $service->section('nope', $service->buildFilter('30_days')))->toThrow(InvalidArgumentException::class);
});

it('keeps the sparkline and ai series inside today', function (): void {
    aaFreezeNow('2026-10-12 12:00:00');
    [$t] = aaTherapist();
    DB::table('case_agent_brief_requests')->count();

    $cards = aaSection('kpi_secondary')['cards'];

    expect(collect($cards)->firstWhere('key', 'ai_requests')['value'])->toBe(0)
        ->and(aaSection('usage')['ai']['empty'])->toBeTrue();
    Carbon::setTestNow();
});
