<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Livewire\Livewire;

/*
 * Clinical insights slot: "Pain relief vs lasting change".
 *
 * relief  = mean(before − after) over scored sessions dated in the period
 * lasting = median(first session's before − latest session's after) over
 *           cases with >= 2 scored sessions in the period
 *
 * A session is scored only when BOTH pain values are present.
 */

function painFilter(User $therapist, string $from = '2026-06-01', string $to = '2026-06-30'): AnalyticsFilterData
{
    return new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse($from)->startOfDay(),
        Carbon::parse($to)->endOfDay(),
    );
}

function painCase(User $therapist): Injury
{
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    return Injury::factory()->forPatient($patient)->create(['status' => 'active']);
}

function painSession(Injury $case, string $date, ?int $before, ?int $after, ?int $loggedBy = null): WorkoutSession
{
    return WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $loggedBy ?? $case->therapist_id,
        'session_date' => $date,
        'pain_level_before' => $before,
        'pain_level_after' => $after,
    ]);
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 09:00:00');
    $this->therapist = User::factory()->therapist()->create();
    $this->service = app(AnalyticsService::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('averages relief within a session over scored sessions in the period', function (): void {
    // Ten sessions across two cases: relief of 2 on eight, 4 on two → mean 2.4.
    $a = painCase($this->therapist);
    $b = painCase($this->therapist);

    foreach (range(1, 4) as $day) {
        painSession($a, "2026-06-0{$day}", 6, 4);
        painSession($b, "2026-06-0{$day}", 7, 5);
    }
    painSession($a, '2026-06-10', 6, 2);
    painSession($b, '2026-06-10', 7, 3);

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['relief_sessions'])->toBe(10)
        ->and($pain['relief'])->toBe(2.4)
        ->and($pain['relief_sparse'])->toBeFalse();
});

it('takes the median first-to-latest drop across cases', function (): void {
    // Five cases, each first-before minus latest-after: 1, 2, 3, 5, 6 → median 3.
    foreach ([[7, 6], [7, 5], [8, 5], [8, 3], [9, 3]] as [$firstBefore, $latestAfter]) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', $firstBefore, $firstBefore - 1);
        painSession($case, '2026-06-09', $firstBefore - 1, $latestAfter);
    }

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['lasting_cases'])->toBe(5)
        ->and($pain['lasting'])->toBe(3.0);
});

it('measures lasting change from the first session to the latest, not any middle one', function (): void {
    foreach (range(1, 5) as $i) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', 8, 6);   // first: before 8
        painSession($case, '2026-06-05', 3, 1);   // a good day in the middle
        painSession($case, '2026-06-12', 6, 5);   // latest: after 5
    }

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['lasting'])->toBe(3.0);
});

it('averages the middle two values when the case count is even', function (): void {
    foreach ([1, 2, 4, 5, 6, 8] as $drop) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', 9, 8);
        painSession($case, '2026-06-09', 8, 9 - $drop);
    }

    // Sorted drops 1, 2, 4, 5, 6, 8 → (4 + 5) / 2.
    expect($this->service->getClinicalPainChange(painFilter($this->therapist))['lasting'])->toBe(4.5);
});

it('publishes relief exactly at the session threshold and withholds it one below', function (): void {
    $min = AnalyticsService::PAIN_MIN_SESSIONS;
    $case = painCase($this->therapist);

    foreach (range(1, $min - 1) as $day) {
        painSession($case, sprintf('2026-06-%02d', $day), 6, 3);
    }

    $below = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($below['relief'])->toBeNull()
        ->and($below['relief_sessions'])->toBe($min - 1)
        ->and($below['relief_sparse'])->toBeTrue()
        ->and($below['has_data'])->toBeTrue();

    painSession($case, '2026-06-28', 6, 3);

    $at = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($at['relief'])->toBe(3.0)
        ->and($at['relief_sessions'])->toBe($min)
        ->and($at['relief_sparse'])->toBeFalse();
});

it('publishes lasting change exactly at the case threshold and withholds it one below', function (): void {
    $min = AnalyticsService::PAIN_MIN_CASES;

    foreach (range(1, $min - 1) as $i) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', 7, 6);
        painSession($case, '2026-06-09', 6, 4);
    }

    $below = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($below['lasting'])->toBeNull()
        ->and($below['lasting_cases'])->toBe($min - 1)
        ->and($below['lasting_sparse'])->toBeTrue()
        ->and($below['reading'])->toBeNull();

    $case = painCase($this->therapist);
    painSession($case, '2026-06-02', 7, 6);
    painSession($case, '2026-06-09', 6, 4);

    $at = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($at['lasting'])->toBe(3.0)
        ->and($at['lasting_cases'])->toBe($min);
});

it('does not count a case with only one scored session towards lasting change', function (): void {
    $case = painCase($this->therapist);
    painSession($case, '2026-06-02', 8, 2);

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['lasting_cases'])->toBe(0)
        ->and($pain['relief_sessions'])->toBe(1);
});

it('ignores sessions missing either pain value', function (): void {
    $case = painCase($this->therapist);
    painSession($case, '2026-06-02', 8, 4);     // scored
    painSession($case, '2026-06-05', null, 3);  // unscored
    painSession($case, '2026-06-08', 6, null);  // unscored
    painSession($case, '2026-06-11', null, null);

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    // Only one scored session: counted for relief, not enough for a case delta.
    expect($pain['relief_sessions'])->toBe(1)
        ->and($pain['lasting_cases'])->toBe(0);
});

it('uses only scored sessions to pick a case first and latest session', function (): void {
    $case = painCase($this->therapist);
    painSession($case, '2026-06-01', null, 5);  // earliest, but unscored
    painSession($case, '2026-06-03', 8, 7);     // first scored
    painSession($case, '2026-06-09', 6, 4);     // latest scored
    painSession($case, '2026-06-12', 5, null);  // latest, but unscored

    $raw = app(\App\Domains\Analytics\Physio\Repositories\AnalyticsRepository::class)
        ->getPainChange((int) $this->therapist->id, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')->endOfDay());

    expect($raw['case_deltas'])->toBe([4.0]);
});

it('excludes sessions dated outside the period', function (): void {
    $case = painCase($this->therapist);
    painSession($case, '2026-05-30', 9, 1);
    painSession($case, '2026-07-01', 9, 1);
    painSession($case, '2026-06-10', 5, 4);

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['relief_sessions'])->toBe(1);
});

it('scopes to the therapist own cases and own sessions', function (): void {
    $other = User::factory()->therapist()->create();

    // The other therapist's case: never counted.
    $otherCase = painCase($other);
    painSession($otherCase, '2026-06-02', 9, 1);
    painSession($otherCase, '2026-06-09', 9, 1);

    // A session logged by the other therapist on this therapist's case: not counted.
    $mine = painCase($this->therapist);
    painSession($mine, '2026-06-02', 7, 5);
    painSession($mine, '2026-06-05', 9, 0, loggedBy: (int) $other->id);

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['relief_sessions'])->toBe(1)
        ->and($pain['lasting_cases'])->toBe(0);
});

it('excludes cases whose patient link was removed', function (): void {
    $case = painCase($this->therapist);
    painSession($case, '2026-06-02', 8, 6);
    painSession($case, '2026-06-09', 6, 3);

    Patient::query()
        ->where('therapist_id', $this->therapist->id)
        ->where('user_id', $case->user_id)
        ->first()
        ->delete();

    expect($this->service->getClinicalPainChange(painFilter($this->therapist))['relief_sessions'])->toBe(0);
});

it('reads carry-over only when lasting change clearly exceeds in-session relief', function (): void {
    // Relief 1 per session; each case drops 8 → 4 across the case (lasting 4).
    foreach (range(1, 5) as $i) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', 8, 7);
        painSession($case, '2026-06-09', 5, 4);
    }

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['relief'])->toBe(1.0)
        ->and($pain['lasting'])->toBe(4.0)
        ->and($pain['reading'])->toContain('carry over');
});

it('reads pain returning between visits when the two figures are close', function (): void {
    // Each session drops 7 → 4, but every visit starts at 7 again: lasting 3 = relief 3.
    foreach (range(1, 5) as $i) {
        $case = painCase($this->therapist);
        painSession($case, '2026-06-02', 7, 4);
        painSession($case, '2026-06-09', 7, 4);
    }

    $pain = $this->service->getClinicalPainChange(painFilter($this->therapist));

    expect($pain['relief'])->toBe(3.0)
        ->and($pain['lasting'])->toBe(3.0)
        ->and($pain['reading'])->toContain('return between visits');
});

it('renders the pain card in the Clinical insights slot on a plan that grants it', function (): void {
    TherapistProfile::factory()->physicalTherapist()->for($this->therapist)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::basicFeatures()]);
    Subscription::factory()->create(['therapist_id' => $this->therapist->id, 'plan_id' => $plan->id]);

    $this->actingAs($this->therapist);

    Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->assertSee('Clinical insights')
        ->assertSee('Pain relief vs lasting change')
        ->assertSee('No scored sessions in this period')
        // Case completion moved out of the slot, into the caseload row.
        ->assertSee('Case completion rate');
});

it('locks the pain card on a plan that does not grant it', function (): void {
    TherapistProfile::factory()->physicalTherapist()->for($this->therapist)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => SubscriptionPlanFeatureCatalog::starterFeatures()]);
    Subscription::factory()->create(['therapist_id' => $this->therapist->id, 'plan_id' => $plan->id]);

    $this->actingAs($this->therapist);

    $page = Livewire::test(Analysis::class)
        ->assertSee('Pain relief vs lasting change')
        ->assertDontSee('Within a session')
        ->instance();

    expect($page->resolvedClinicalPainChange())->toBeNull();
});
