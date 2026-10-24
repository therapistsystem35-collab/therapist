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
        appointmentsByStatus: $data['appointmentsByStatus'],
        casesOpenedVsClosed: $data['casesOpenedVsClosed'],
        caseCompletionRate: $data['caseCompletionRate'],
        busiestDays: $data['busiestDays'],
        peakHours: $data['peakHours'],
        unbookedPatients: $data['unbookedPatients'],
        exerciseUsage: $data['exerciseUsage'],
        bodyAreas: $data['bodyAreas'],
        remindersSentStat: $data['remindersSentStat'],
        remindersSent: $data['remindersSent'],
        noShowBySlot: $data['noShowBySlot'],
        bookingLeadTime: $data['bookingLeadTime'],
        clinicalPainChange: $data['clinicalPainChange'],
    );
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 10:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/*
 * Starter grants busiest days + mid-treatment together, so it now gets the
 * insight. A plan granting neither still gets none — that is what the gate is
 * for, and it is asserted with an explicitly empty metric list.
 */
it('omits the weekly insight from the daily briefing when the plan grants neither dependency', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::defaultFeatures());

    $briefing = app(GetDailyBriefingAction::class)->execute($user->load('therapistProfile'));

    expect($briefing->insightMessage)->toBe('');
});

it('keeps the weekly insight on the starter plan, which grants both dependencies', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::starterFeatures());

    $briefing = app(GetDailyBriefingAction::class)->execute($user->load('therapistProfile'));

    expect($briefing->insightMessage)->not->toBe('');
});

it('renders no insight section in the briefing modal when neither dependency is granted', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::defaultFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioDailyBriefing::class)
        ->call('loadForOpen')
        ->assertSet('loaded', true)
        ->assertDontSeeHtml('physio-daily-briefing__insight');
});

it('renders the insight section in the briefing modal on the basic plan', function (): void {
    $user = analyticsPlanGatingTherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($user);

    Livewire::test(PhysioDailyBriefing::class)
        ->call('loadForOpen')
        ->assertSet('loaded', true)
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

    // Starter grants stat cards, case completion, busiest days and mid-treatment.
    expect($data['casesOpenedVsClosed'])->toBeNull()
        ->and($data['peakHours'])->toBeNull()
        ->and($data['clinicalPainChange'])->toBeNull()
        ->and($data['exerciseUsage'])->toBeNull()
        ->and($data['bodyAreas'])->toBeNull()
        ->and($data['remindersSentStat'])->toBeNull()
        ->and($data['remindersSent'])->toBeNull()
        ->and($data['noShowBySlot'])->toBeNull()
        ->and($data['bookingLeadTime'])->toBeNull()
        ->and($data['statCards'])->toBeArray()
        ->and($data['caseCompletionRate'])->toBeArray()
        ->and($data['busiestDays'])->toBeArray()
        ->and($data['unbookedPatients'])->toBeArray()
        ->and($data['appointmentsByStatus'])->toBeArray();
});

it('omits gated sheets from the Excel workbook', function (): void {
    $user = analyticsPlanGatingTherapist(analyticsPlanGatingExportsWithStarterMetrics());

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));
    $titles = array_map(
        static fn (object $sheet): string => $sheet->title(),
        analyticsPlanGatingWorkbook($data)->sheets(),
    );

    expect($titles)->toBe([
        'Summary',
        'Appointments',
        'Case Completion',
        'Scheduling',
        'Nothing Booked',
    ]);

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

    // Sheet order follows the page: summary and outcomes, reminders,
    // scheduling and attendance, the named patient list, then reference.
    expect(array_map(
        static fn (object $sheet): string => $sheet->title(),
        analyticsPlanGatingWorkbook($data)->sheets(),
    ))->toBe([
        'Summary',
        'Appointments',
        'Pain Change',
        'Reminders',
        'Cases',
        'Case Completion',
        'No-Show Rate',
        'Booking Lead Time',
        'Scheduling',
        'Nothing Booked',
        'Exercise Usage',
        'Body Areas',
    ]);
});

it('omits gated sections from the PDF report', function (): void {
    $user = analyticsPlanGatingTherapist(analyticsPlanGatingExportsWithStarterMetrics());
    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData(analyticsPlanGatingFilter($user));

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
        'unbookedPatients' => null,
        'exerciseUsage' => null,
        'bodyAreas' => null,
        'remindersSentStat' => $data['remindersSentStat'],
        'remindersSent' => $data['remindersSent'],
        'noShowBySlot' => $data['noShowBySlot'],
        'bookingLeadTime' => $data['bookingLeadTime'],
        'clinicalPainChange' => $data['clinicalPainChange'],
        'logoDataUri' => '',
    ])->render();

    expect($html)
        ->toContain('Summary')
        ->toContain('Appointments by status')
        ->toContain('Case completion rate')
        ->not->toContain('Cases opened vs closed')
        ->not->toContain('Peak hours')
        ->not->toContain('Pain relief vs lasting change')
        ->not->toContain('Exercise library usage')
        ->not->toContain('Body areas treated')
        ->not->toContain('WhatsApp reminders sent')
        ->not->toContain('No-show rate by weekday and hour')
        ->not->toContain('Booking lead time');

    $binary = app(ExportPhysioAnalyticsPdfAction::class)->execute(
        analyticsPlanGatingFilter($user),
        'Test Therapist',
        'monthly',
        '',
        '',
    );

    expect($binary->contents)->toStartWith('%PDF');
});
