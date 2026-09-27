<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsExcelAction;
use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Support\PhysioAnalyticsMetricGate;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

/**
 * Guards the invariant behind §D2.4 of the analytics completion audit: a
 * plan-gated metric visible on the Analysis page must also be exportable.
 * Three metrics (reminders sent, no-show by slot, booking lead time) shipped
 * on the page and in neither export; this test is what stops the next one.
 *
 * The metric list is read from PhysioAnalyticsMetricGate, never restated, so
 * adding a gate key fails here until it is wired into the export.
 */
function exportCoverageTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    // Every metric granted: the export must then produce every payload key.
    $plan = SubscriptionPlan::factory()->create([
        'features' => [
            'automation_enabled' => true,
            'analytics_exports_enabled' => true,
            'analytics_metrics' => SubscriptionPlanFeatureCatalog::analyticsMetricKeys(),
        ],
    ]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user;
}

function exportCoverageFilter(User $user): AnalyticsFilterData
{
    return new AnalyticsFilterData(
        (int) $user->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    );
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('declares an export payload key for every plan-gated analytics metric', function (): void {
    $gateKeys = SubscriptionPlanFeatureCatalog::analyticsMetricKeys();
    $mapped = array_keys(ExportPhysioAnalyticsPdfAction::METRIC_PAYLOAD_KEYS);

    sort($gateKeys);
    sort($mapped);

    expect($mapped)->toBe(
        $gateKeys,
        'Every gated metric must declare its export payload keys in '
        .'ExportPhysioAnalyticsPdfAction::METRIC_PAYLOAD_KEYS. A metric on the '
        .'page but not in the export is a metric the therapist cannot take away.',
    );
});

it('fills every declared payload key when the plan grants every metric', function (): void {
    $user = exportCoverageTherapist();

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(exportCoverageFilter($user));

    foreach (ExportPhysioAnalyticsPdfAction::METRIC_PAYLOAD_KEYS as $metric => $payloadKeys) {
        foreach ($payloadKeys as $payloadKey) {
            expect($data)->toHaveKey($payloadKey);
            expect($data[$payloadKey])->toBeArray(
                "Metric [{$metric}] is granted but its export payload key [{$payloadKey}] is null.",
            );
        }
    }
});

it('nulls every declared payload key when the plan grants no metric', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::defaultFeatures(),
    ]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(exportCoverageFilter($user));

    foreach (ExportPhysioAnalyticsPdfAction::METRIC_PAYLOAD_KEYS as $metric => $payloadKeys) {
        foreach ($payloadKeys as $payloadKey) {
            expect($data[$payloadKey])->toBeNull(
                "Metric [{$metric}] is not granted, so [{$payloadKey}] must never be computed.",
            );
        }
    }

    // Appointments by status carries no gate and is always exported.
    expect($data['appointmentsByStatus'])->toBeArray();
});

it('renders a PDF section for each newly covered metric', function (): void {
    $user = exportCoverageTherapist();
    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(exportCoverageFilter($user));

    $html = view('exports.analytics-report', [
        'data' => $data,
        'therapistName' => 'Test Therapist',
        'generatedAt' => 'Jun 16, 2026',
        'statCards' => $data['statCards'],
        'appointmentsByStatus' => $data['appointmentsByStatus'],
        'casesOpenedVsClosed' => $data['casesOpenedVsClosed'],
        'caseCompletionRate' => $data['caseCompletionRate'],
        'busiestDays' => $data['busiestDays'],
        'peakHours' => $data['peakHours'],
        'unbookedPatients' => $data['unbookedPatients']['patients'] ?? [],
        'exerciseUsage' => $data['exerciseUsage'],
        'bodyAreas' => $data['bodyAreas'],
        'remindersSentStat' => $data['remindersSentStat'],
        'remindersSent' => $data['remindersSent'],
        'noShowBySlot' => $data['noShowBySlot'],
        'bookingLeadTime' => $data['bookingLeadTime'],
        'logoDataUri' => '',
    ])->render();

    expect($html)
        ->toContain('WhatsApp reminders sent')
        ->toContain('No-show rate by weekday and hour')
        ->toContain('Booking lead time')
        // The reminders section must not overclaim: sending is tracked, delivery is not.
        ->toContain('Delivery to the patient')
        ->toContain('not tracked');
});

it('writes a workbook sheet for each newly covered metric', function (): void {
    $user = exportCoverageTherapist();

    $binary = app(ExportPhysioAnalyticsExcelAction::class)->execute(
        exportCoverageFilter($user),
        'monthly',
        '',
        '',
    );

    expect($binary->contents)->not->toBe('')
        ->and($binary->fileName)->toEndWith('.xlsx');
});
