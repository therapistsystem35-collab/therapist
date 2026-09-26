<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Actions\ExportPhysioAnalyticsPdfAction;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

/**
 * One patient user linked to therapist A and therapist B (one patients row
 * each). A owns one open Knee/Mild case; B owns an open Shoulder/Severe case
 * and a closed Hip/Moderate case. A also has a soft-deleted (unlinked)
 * patient row whose Ankle case must not count either.
 *
 * @return array{therapistA: User, filter: AnalyticsFilterData}
 */
function crossTherapistCaseFixture(): array
{
    Carbon::setTestNow('2026-06-16 10:00:00');

    $therapistA = User::factory()->therapist()->create();
    $therapistB = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapistA)->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapistB)->create();

    $sharedPatientUser = User::factory()->patient()->create();

    $rowA = Patient::factory()->create(['user_id' => $sharedPatientUser->id, 'therapist_id' => $therapistA->id]);
    $rowB = Patient::factory()->create(['user_id' => $sharedPatientUser->id, 'therapist_id' => $therapistB->id]);

    Injury::factory()->forPatient($rowA)->create([
        'body_area' => 'Knee',
        'severity' => 'mild',
        'injury_date' => '2026-06-05',
        'status' => 'active',
        'end_date' => null,
    ]);

    Injury::factory()->forPatient($rowB)->create([
        'body_area' => 'Shoulder',
        'severity' => 'severe',
        'injury_date' => '2026-06-06',
        'status' => 'active',
        'end_date' => null,
    ]);

    Injury::factory()->forPatient($rowB)->create([
        'body_area' => 'Hip',
        'severity' => 'moderate',
        'injury_date' => '2026-06-02',
        'status' => 'closed',
        'end_date' => '2026-06-10',
    ]);

    $unlinkedRow = Patient::factory()->create(['therapist_id' => $therapistA->id]);
    Injury::factory()->forPatient($unlinkedRow)->create([
        'body_area' => 'Ankle',
        'severity' => 'severe',
        'injury_date' => '2026-06-07',
        'status' => 'active',
        'end_date' => null,
    ]);
    $unlinkedRow->delete();

    return [
        'therapistA' => $therapistA,
        'filter' => new AnalyticsFilterData(
            (int) $therapistA->id,
            Carbon::parse('2026-06-01')->startOfDay(),
            Carbon::parse('2026-06-30')->endOfDay(),
        ),
    ];
}

afterEach(function (): void {
    Carbon::setTestNow();
});

it('counts only the therapist own cases in opened vs closed', function (): void {
    ['filter' => $filter] = crossTherapistCaseFixture();

    $result = app(AnalyticsService::class)->getCasesOpenedVsClosed($filter);

    expect(array_sum($result['opened']))->toBe(1)
        ->and(array_sum($result['closed']))->toBe(0);
});

it('lists only the therapist own body areas', function (): void {
    ['filter' => $filter] = crossTherapistCaseFixture();

    $result = app(AnalyticsService::class)->getBodyAreas($filter);

    expect($result['labels'])->toBe(['Knee'])
        ->and($result['counts'])->toBe([1]);
});

it('counts only the therapist own case severities', function (): void {
    ['filter' => $filter] = crossTherapistCaseFixture();

    $result = app(AnalyticsService::class)->getCaseSeverity($filter);

    expect($result['labels'])->toBe(['Mild'])
        ->and($result['counts'])->toBe([1]);
});

it('computes case completion from the therapist own cases only', function (): void {
    ['filter' => $filter] = crossTherapistCaseFixture();

    $result = app(AnalyticsService::class)->getCaseCompletionRate($filter);

    expect($result['closed_this_period'])->toBe(0)
        ->and($result['caseload_in_period'])->toBe(1)
        ->and($result['total_active'])->toBe(1);
});

it('keeps other therapists cases out of the export payload', function (): void {
    ['therapistA' => $therapistA, 'filter' => $filter] = crossTherapistCaseFixture();

    $plan = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::basicFeatures()]);
    Subscription::factory()->create(['therapist_id' => $therapistA->id, 'plan_id' => $plan->id]);

    $data = app(ExportPhysioAnalyticsPdfAction::class)->buildExportData($filter);

    expect(array_sum($data['casesOpenedVsClosed']['opened']))->toBe(1)
        ->and(array_sum($data['casesOpenedVsClosed']['closed']))->toBe(0)
        ->and($data['bodyAreas']['labels'])->toBe(['Knee'])
        ->and($data['caseSeverity']['labels'])->toBe(['Mild'])
        ->and($data['caseCompletionRate']['caseload_in_period'])->toBe(1)
        ->and($data['caseCompletionRate']['total_active'])->toBe(1);
});
