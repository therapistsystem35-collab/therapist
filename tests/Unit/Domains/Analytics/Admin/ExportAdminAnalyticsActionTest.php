<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Analytics\Admin\Actions\ExportAdminAnalyticsAction;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

it('exports a CSV binary and writes an audit log entry', function (): void {
    $admin = User::factory()->admin()->create();

    $filter = new AdminAnalyticsFilterData(
        Carbon::parse('2026-07-01')->startOfDay(),
        Carbon::parse('2026-07-31')->endOfDay(),
    );

    $binary = app(ExportAdminAnalyticsAction::class)->generate(
        new AdminAnalyticsExportData(
            adminUserId: $admin->id,
            filter: $filter,
            period: 'monthly',
            dateFrom: '',
            dateTo: '',
        ),
    );

    expect($binary->mimeType)->toContain('text/csv')
        ->and($binary->contents)->not->toBe('')
        ->and(AuditLog::query()->where('action', 'admin.analytics_exported')->exists())->toBeTrue();
});

it('exposes a public cache ttl constant for the page', function (): void {
    expect(AdminAnalyticsService::CACHE_TTL_SECONDS)->toBe(120);
});
