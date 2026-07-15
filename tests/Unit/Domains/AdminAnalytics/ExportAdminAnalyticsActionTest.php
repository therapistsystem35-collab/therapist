<?php

declare(strict_types=1);

use App\Domains\AdminAnalytics\Actions\ExportAdminAnalyticsAction;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsExportData;
use App\Domains\AdminAnalytics\DTO\AdminAnalyticsFilterData;
use App\Domains\AdminAnalytics\Services\AdminAnalyticsService;
use App\Domains\System_Loggings\Models\AuditLog;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

it('exports a CSV response and writes an audit log entry', function (): void {
    $admin = User::factory()->admin()->create();

    $filter = new AdminAnalyticsFilterData(
        Carbon::parse('2026-07-01')->startOfDay(),
        Carbon::parse('2026-07-31')->endOfDay(),
    );

    $response = app(ExportAdminAnalyticsAction::class)->execute(
        new AdminAnalyticsExportData(
            adminUserId: $admin->id,
            filter: $filter,
            period: 'monthly',
            dateFrom: '',
            dateTo: '',
        ),
    );

    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and(AuditLog::query()->where('action', 'admin.analytics_exported')->exists())->toBeTrue();
});

it('exposes a public cache ttl constant for the page', function (): void {
    expect(AdminAnalyticsService::CACHE_TTL_SECONDS)->toBe(120);
});
