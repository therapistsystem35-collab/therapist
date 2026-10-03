<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Analytics\Admin\Actions\ExportAdminAnalyticsAction;
use App\Domains\Analytics\Admin\DTO\AdminAnalyticsExportData;
use App\Domains\Analytics\Admin\Services\AdminAnalyticsService;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('exports the page overview definitions and records the applied filters', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(['subscription_ends_at' => now()->addMonth()]);
    $subscription = Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'currency' => 'USD',
        'amount' => 125,
        'paid_at' => '2026-07-15 12:00:00',
    ]);
    $filter = app(AdminAnalyticsService::class)->buildFilter('custom', '2026-07-01', '2026-07-31', false);
    $pageOverview = app(AdminAnalyticsService::class)->getOverview($filter);

    $binary = app(ExportAdminAnalyticsAction::class)->generate(new AdminAnalyticsExportData(
        adminUserId: $admin->id,
        filter: $filter,
        period: 'custom',
        dateFrom: '2026-07-01',
        dateTo: '2026-07-31',
        compare: false,
    ));
    $csvRows = collect(preg_split('/\R/', trim($binary->contents)))
        ->map(static fn (string $line): array => str_getcsv($line));
    $grossRevenue = $csvRows->first(static fn (array $row): bool => ($row[1] ?? null) === 'Gross paid revenue');
    $averageRevenue = $csvRows->first(static fn (array $row): bool => ($row[1] ?? null) === 'Average revenue per paying therapist');
    $pageRevenue = collect($pageOverview['revenue'])->firstWhere('currency', 'USD');

    expect($binary->mimeType)->toContain('text/csv')
        ->and($binary->contents)->toContain('Active therapists')
        ->and($binary->contents)->toContain('Send success rate')
        ->and((float) $grossRevenue[2])->toBe($pageRevenue['amount'])
        ->and($grossRevenue[3])->toBe($pageRevenue['currency'])
        ->and((float) $averageRevenue[2])->toBe($pageRevenue['average_per_paying_therapist'])
        ->and($averageRevenue[3])->toBe($pageRevenue['currency']);

    $audit = AuditLog::query()->where('action', 'admin.analytics_exported')->firstOrFail();
    expect($audit->new_values['preset'])->toBe('custom')
        ->and($audit->new_values['compare'])->toBeFalse();
});
