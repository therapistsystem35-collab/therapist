<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsExcelAction;
use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Exports\AnalyticsExport;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Actions\GetDailyBriefingAction;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Livewire\PhysioDailyBriefing;
use Carbon\Carbon;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $features
 */
function analyticsPlanGatingTherapist(array $features): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create(['features' => $features]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user;
}

function analyticsPlanGatingFilter(User $user): AnalyticsFilterData
{
    return new AnalyticsFilterData(
        (int) $user->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    );
}

/** Starter metrics, but with exports switched on — the admin-editable combination that used to leak. */
function analyticsPlanGatingExportsWithStarterMetrics(): array
{
    return [
        ...SubscriptionPlanFeatureCatalog::starterFeatures(),
        'analytics_exports_enabled' => true,
    ];
}

/**
 * @param  array<string, mixed>  $data
 */
function analyticsPlanGatingWorkbook(array $data): AnalyticsExport
{
    return new AnalyticsExport(
        statCards: $data['statCards'],
        bookedVsCompleted: $data['bookedVsCompleted'],
        appointmentStatus: $data['appointmentStatus'],
        casesOpenedVsClosed: $data['casesOpenedVsClosed'],
        bodyAreas: $data['bodyAreas'],
        caseSeverity: $data['caseSeverity'],
        busiestDays: $data['busiestDays'],
        peakHours: $data['peakHours'],
        inactivePatients: $data['inactivePatients'],
    );
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('omits the weekly insight from the daily briefing on the starter plan', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::starterFeatures());

    $briefing = app(GetDailyBriefingAction::class)->execute($user->load('therapistProfile'));

    expect($briefing->insightMessage)->toBe('');
});

it('renders no insight section in the briefing modal on the starter plan', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioDailyBriefing::class)
        ->call('openBriefing')
        ->assertSet('open', true)
        ->assertDontSeeHtml('physio-daily-briefing__insight');
});

it('renders the insight section in the briefing modal on the basic plan', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioDailyBriefing::class)
        ->call('openBriefing')
        ->assertSet('open', true)
        ->assertSeeHtml('physio-daily-briefing__insight');
});

it('keeps the weekly insight in the daily briefing on the basic plan', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());

    $briefing = app(GetDailyBriefingAction::class)->execute($user->load('therapistProfile'));

    expect($briefing->insightMessage)->not->toBe('');
});

it('does not compute metrics the starter plan does not grant', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::starterFeatures());

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));

    expect($data['casesOpenedVsClosed'])->toBeNull()
        ->and($data['busiestDays'])->toBeNull()
        ->and($data['peakHours'])->toBeNull()
        ->and($data['inactivePatients'])->toBeNull()
        ->and($data['statCards'])->toBeArray()
        ->and($data['appointmentStatus'])->toBeArray()
        ->and($data['bodyAreas'])->toBeArray()
        ->and($data['caseSeverity'])->toBeArray()
        ->and($data['caseCompletionRate'])->toBeArray()
        ->and($data['bookedVsCompleted'])->toBeArray();
});

it('omits gated sheets from the Excel workbook', function (): void {
    $user = analyticsPlanGatingTherapist(analyticsPlanGatingExportsWithStarterMetrics());

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));
    $titles = array_map(
        static fn (object $sheet): string => $sheet->title(),
        analyticsPlanGatingWorkbook($data)->sheets(),
    );

    expect($titles)->toBe(['Summary', 'Appointments', 'Appointment Status', 'Body Areas', 'Case Severity']);

    $binary = app(ExportPhysioAnalyticsExcelAction::class)->execute(
        analyticsPlanGatingFilter($user),
        'monthly',
        '',
        '',
    );

    expect($binary->contents)->not->toBe('');
});

it('keeps every sheet for a plan that grants every metric', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));

    expect(analyticsPlanGatingWorkbook($data)->sheets())->toHaveCount(8);
});

it('omits gated sections from the PDF report', function (): void {
    $user = analyticsPlanGatingTherapist(analyticsPlanGatingExportsWithStarterMetrics());
    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));

    $html = view('exports.analytics-report', [
        'data' => $data,
        'therapistName' => 'Test Therapist',
        'generatedAt' => 'Jun 16, 2026',
        'statCards' => $data['statCards'],
        'bookedVsCompleted' => $data['bookedVsCompleted'],
        'appointmentStatus' => $data['appointmentStatus'],
        'casesOpenedVsClosed' => $data['casesOpenedVsClosed'],
        'bodyAreas' => $data['bodyAreas'],
        'caseSeverity' => $data['caseSeverity'],
        'caseCompletionRate' => $data['caseCompletionRate'],
        'busiestDays' => $data['busiestDays'],
        'peakHours' => $data['peakHours'],
        'inactivePatients' => null,
        'logoDataUri' => '',
    ])->render();

    expect($html)
        ->toContain('Summary')
        ->toContain('Appointment status')
        ->toContain('Body areas treated')
        ->toContain('Case completion rate')
        ->not->toContain('Cases opened vs closed')
        ->not->toContain('Busiest days')
        ->not->toContain('Peak hours')
        ->not->toContain('Inactive patients');

    $binary = app(ExportPhysioAnalyticsPdfAction::class)->execute(
        analyticsPlanGatingFilter($user),
        'Test Therapist',
        'monthly',
        '',
        '',
    );

    expect($binary->contents)->toStartWith('%PDF');
});
