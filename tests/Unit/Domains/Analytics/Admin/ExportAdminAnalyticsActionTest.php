<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Analytics\Admin\Actions\ExportAdminAnalyticsAction;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

require_once __DIR__.'/../../../../Support/admin-analytics-fixtures.php';

afterEach(fn () => Carbon::setTestNow());

it('exports the KPI rows and every chart as its own block and records the applied filters', function (): void {
    aaFreezeNow('2026-10-12 12:00:00');
    $admin = User::factory()->admin()->create();
    [$therapist] = aaTherapist(['payment' => 'real', 'paid_at' => Carbon::parse('2026-10-05 12:00:00', 'Asia/Beirut')]);
    aaAppointment($therapist, '2026-10-06');
    $filter = app(AdminAnalyticsService::class)->buildFilter('custom', '2026-10-01', '2026-10-10', false);

    $binary = app(ExportAdminAnalyticsAction::class)->generate(new AdminAnalyticsExportData(
        adminUserId: $admin->id,
        filter: $filter,
        period: 'custom',
        compare: false,
    ));
    $rows = collect(preg_split('/\R/', trim($binary->contents)))->map(static fn (string $line): array => str_getcsv($line));
    $titles = $rows->filter(static fn (array $row): bool => count($row) === 1 && ($row[0] ?? '') !== '')->map(static fn (array $row): string => $row[0])->values();
    $revenue = $rows->first(static fn (array $row): bool => ($row[0] ?? null) === 'USD' && ($row[1] ?? null) === '50');

    expect($binary->mimeType)->toContain('text/csv')
        ->and($binary->fileName)->toContain('theralink-admin-analytics-custom')
        ->and($titles->all())->toContain('Key metrics (primary)', 'Key metrics (secondary)', 'Revenue', 'Platform growth', 'Subscription status', 'Therapist funnel', 'Engagement segments', 'Sessions', 'When sessions happen', 'Patients per therapist', 'Sessions per therapist', 'WhatsApp messages', 'AI usage', 'Top therapists', 'Needs attention')
        ->and($rows->first(static fn (array $row): bool => ($row[1] ?? null) === 'Period start')[2])->toBe('2026-10-01')
        ->and($rows->first(static fn (array $row): bool => ($row[1] ?? null) === 'Period end (exclusive)')[2])->toBe('2026-10-11')
        ->and($revenue)->not->toBeNull();

    $audit = AuditLog::query()->where('action', 'admin.analytics_exported')->firstOrFail();
    expect($audit->new_values['preset'])->toBe('custom')
        ->and($audit->new_values['compare'])->toBeFalse();
});

it('neutralises spreadsheet formulas in exported text', function (): void {
    aaFreezeNow('2026-10-12 12:00:00');
    $admin = User::factory()->admin()->create();
    aaTherapist(['user' => ['first_name' => '=HYPERLINK("x")', 'last_name' => 'Evil', 'last_seen_at' => null], 'ends' => now()->subDay()]);
    $filter = app(AdminAnalyticsService::class)->buildFilter('30_days');

    $binary = app(ExportAdminAnalyticsAction::class)->generate(new AdminAnalyticsExportData($admin->id, $filter, '30_days'));

    expect($binary->contents)->toContain("'=HYPERLINK")
        ->and($binary->contents)->not->toContain("\n=HYPERLINK");
});
