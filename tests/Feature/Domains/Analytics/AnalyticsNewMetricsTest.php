<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Actions\CloseAppointmentAtEndTimeAction;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Livewire\Livewire;

function newMetricsFilter(User $therapist, string $from = '2026-06-01', string $to = '2026-06-30'): AnalyticsFilterData
{
    return new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse($from)->startOfDay(),
        Carbon::parse($to)->endOfDay(),
    );
}

/**
 * @param  array<string, mixed>  $attributes
 */
function newMetricsAppointment(User $therapist, Patient $patient, array $attributes): AppointmentSchedule
{
    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'time' => '10:00:00',
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 09:00:00');
    $this->therapist = User::factory()->therapist()->create();
    $this->patient = Patient::factory()->create(['therapist_id' => $this->therapist->id]);
    $this->service = app(AnalyticsService::class);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

// ── No-show rate by weekday and hour ─────────────────────────────────────────

it('rates no-shows per weekday and hour and counts auto-closed completions as attended', function (): void {
    // All Mondays at 10:00, so one weekday/hour cell carries the whole sample.
    // 5 missed + 6 completed = 11, including one auto-closed completion.
    $mondays = ['2026-06-01', '2026-06-08', '2026-06-15', '2026-06-22', '2026-06-29'];

    foreach ($mondays as $date) {
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'missed']);
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'completed']);
    }

    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-01', 'status' => 'completed']);

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));

    $monday = collect($result['rows'])->firstWhere('day', 'Mon');

    expect($result['has_data'])->toBeTrue()
        ->and($result['overall_rate'])->toBe(45)
        ->and($result['rated'])->toBe(11)
        ->and($result['sparse'])->toBeFalse()
        ->and($result['missed'])->toBe(5)
        ->and($result['attended'])->toBe(6)
        ->and(array_keys($result))->not->toContain('un'.'confirmed')
        ->and($monday['rate'])->toBe(45)
        ->and($monday['sparse'])->toBeFalse()
        ->and($monday['cells'][0]['rate'])->toBe(45)
        ->and($monday['cells'][0]['rated'])->toBe(11)
        ->and($monday['cells'][0]['sparse'])->toBeFalse()
        ->and($result['hours'][0]['label'])->toBe('10am');
});

it('publishes no percentage below the minimum sample, at any level', function (): void {
    // 9 confirmed-or-missed appointments: one short of the threshold everywhere.
    $dates = ['2026-06-01', '2026-06-08', '2026-06-15', '2026-06-22'];

    foreach ($dates as $date) {
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'missed']);
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'completed']);
    }
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-29', 'status' => 'missed']);

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));
    $monday = collect($result['rows'])->firstWhere('day', 'Mon');

    // The grid still renders — the counts are real, only the ratio is withheld.
    expect($result['has_data'])->toBeTrue()
        ->and($result['rated'])->toBe(9)
        ->and($result['overall_rate'])->toBeNull()
        ->and($result['sparse'])->toBeTrue()
        ->and($result['min_sample'])->toBe(AnalyticsService::NO_SHOW_MIN_SAMPLE)
        ->and($monday['rate'])->toBeNull()
        ->and($monday['sparse'])->toBeTrue()
        ->and($monday['cells'][0]['rate'])->toBeNull()
        ->and($monday['cells'][0]['sparse'])->toBeTrue()
        ->and($monday['cells'][0]['rated'])->toBe(9);
});

it('does not render a single missed appointment as a 100% no-show rate', function (): void {
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-01', 'status' => 'missed']);

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));
    $monday = collect($result['rows'])->firstWhere('day', 'Mon');

    expect($result['overall_rate'])->toBeNull()
        ->and($result['missed'])->toBe(1)
        ->and($result['rated'])->toBe(1)
        ->and($monday['cells'][0]['rate'])->toBeNull()
        ->and($monday['cells'][0]['sparse'])->toBeTrue()
        ->and($monday['cells'][0]['intensity_rate'])->toBe(100)
        ->and($monday['cells'][0]['level'])->toBe(4);
});

it('distinguishes an empty cell from one with too few appointments', function (): void {
    // Monday 10:00 has one appointment; Tuesday 10:00 has none.
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-01', 'status' => 'missed']);

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));

    $monday = collect($result['rows'])->firstWhere('day', 'Mon');
    $tuesday = collect($result['rows'])->firstWhere('day', 'Tue');

    expect($monday['cells'][0]['sparse'])->toBeTrue()
        ->and($monday['cells'][0]['rated'])->toBe(1)
        ->and($tuesday['cells'][0]['sparse'])->toBeFalse()
        ->and($tuesday['cells'][0]['rated'])->toBe(0)
        ->and($tuesday['rate'])->toBeNull()
        ->and($tuesday['sparse'])->toBeFalse();
});

it('counts auto-closed completions as attended when no missed appointments exist', function (): void {
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-02', 'status' => 'completed']);

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));

    expect($result['has_data'])->toBeTrue()
        ->and($result['overall_rate'])->toBeNull()
        ->and($result['attended'])->toBe(1)
        ->and($result['rated'])->toBe(1)
        ->and(array_keys($result))->not->toContain('un'.'confirmed');
});

it('shows a 3pm 30 minute auto-closed appointment as completed and counts it in stat cards', function (): void {
    $appointment = newMetricsAppointment($this->therapist, $this->patient, [
        'date' => '2026-06-16',
        'time' => '15:00:00',
        'duration' => 30,
        'status' => 'scheduled',
        'close_job_id' => 'close-3pm',
    ]);

    Carbon::setTestNow('2026-06-16 15:30:00');

    app(CloseAppointmentAtEndTimeAction::class)->execute($appointment->id, 'close-3pm');

    $fresh = $appointment->fresh();
    $cards = $this->service->getStatCards(newMetricsFilter($this->therapist));

    expect($fresh->displayStatusValue())->toBe('completed')
        ->and($fresh->displayStatusLabel())->toBe('Completed')
        ->and($cards['sessions_completed'])->toBe(1);
});

it('ignores scheduled and cancelled appointments in the no-show rate', function (): void {
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-03', 'status' => 'scheduled']);
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-04', 'status' => 'cancelled']);

    // Ten real misses: enough to publish a rate, so the exclusions are visible
    // in the denominator rather than hidden behind the sample threshold.
    foreach (['2026-06-05', '2026-06-06', '2026-06-07', '2026-06-08', '2026-06-09',
        '2026-06-10', '2026-06-11', '2026-06-12', '2026-06-13', '2026-06-14'] as $date) {
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'missed']);
    }

    $result = $this->service->getNoShowBySlot(newMetricsFilter($this->therapist));

    expect($result['missed'])->toBe(10)
        ->and($result['attended'])->toBe(0)
        ->and($result['rated'])->toBe(10)
        ->and($result['overall_rate'])->toBe(100);
});

// ── Booking lead time ────────────────────────────────────────────────────────

it('buckets booking lead time and reports the median', function (): void {
    $book = function (string $date, string $createdAt): void {
        newMetricsAppointment($this->therapist, $this->patient, ['date' => $date, 'status' => 'scheduled'])
            ->forceFill(['created_at' => $createdAt])->save();
    };

    $book('2026-06-10', '2026-06-10 08:00:00'); // same day
    $book('2026-06-11', '2026-06-10 08:00:00'); // 1 day
    $book('2026-06-20', '2026-06-10 08:00:00'); // 10 days
    $book('2026-06-25', '2026-06-10 08:00:00'); // 15 days

    $result = $this->service->getBookingLeadTime(newMetricsFilter($this->therapist));
    $byLabel = array_combine($result['labels'], $result['counts']);

    expect($result['has_data'])->toBeTrue()
        ->and($result['total'])->toBe(4)
        ->and($byLabel['Same day'])->toBe(1)
        ->and($byLabel['1 day'])->toBe(1)
        ->and($byLabel['8–14 days'])->toBe(1)
        ->and($byLabel['15–30 days'])->toBe(1)
        ->and($result['median_days'])->toBe(1)
        ->and($result['same_day_share'])->toBe(25)
        ->and($result['backdated'])->toBe(0);
});

it('excludes backdated appointments from lead time and counts them separately', function (): void {
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-05', 'status' => 'completed'])
        ->forceFill(['created_at' => '2026-06-12 08:00:00'])->save();
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-20', 'status' => 'scheduled'])
        ->forceFill(['created_at' => '2026-06-18 08:00:00'])->save();

    $result = $this->service->getBookingLeadTime(newMetricsFilter($this->therapist));

    expect($result['total'])->toBe(1)
        ->and($result['backdated'])->toBe(1)
        ->and($result['median_days'])->toBe(2);
});

// ── Mid-treatment, nothing booked ────────────────────────────────────────────

it('lists open-case patients with no upcoming appointment, longest wait first', function (): void {
    $withUpcoming = Patient::factory()->create(['therapist_id' => $this->therapist->id]);
    $waitingLonger = Patient::factory()->create(['therapist_id' => $this->therapist->id]);

    foreach ([$this->patient, $withUpcoming, $waitingLonger] as $patient) {
        $case = Injury::factory()->forPatient($patient)->create([
            'status' => 'active',
            'injury_date' => '2026-01-01',
            'end_date' => null,
        ]);
        WorkoutSession::factory()->create([
            'injury_id' => $case->id,
            'therapist_id' => $this->therapist->id,
            'session_date' => $patient->is($waitingLonger) ? '2026-04-01' : '2026-06-01',
        ]);
    }

    // Only this patient has something on the books.
    newMetricsAppointment($this->therapist, $withUpcoming, ['date' => '2026-06-20', 'status' => 'scheduled']);
    // A past scheduled appointment does not count as booked.
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-02', 'status' => 'scheduled']);

    $result = $this->service->getUnbookedPatients(newMetricsFilter($this->therapist));

    expect($result['flagged_count'])->toBe(2)
        ->and(array_column($result['patients'], 'patient_id'))
        ->toBe([$waitingLonger->id, $this->patient->id])
        ->and($result['patients'][0]['days_inactive'])->toBe(76)
        ->and($result['patients'][0]['open_cases_count'])->toBe(1);
});

it('does not flag patients whose only cases are closed', function (): void {
    Injury::factory()->forPatient($this->patient)->create([
        'status' => 'closed',
        'injury_date' => '2026-01-01',
        'end_date' => '2026-03-01',
    ]);

    expect($this->service->getUnbookedPatients(newMetricsFilter($this->therapist))['flagged_count'])->toBe(0);
});

// ── Page wiring ──────────────────────────────────────────────────────────────

it('renders the new metrics with patient links and a book action on the Basic plan', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => SubscriptionPlan::factory()->create([
            'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
        ])->id,
    ]);

    $patient = Patient::factory()->create(['therapist_id' => $user->id]);
    $case = Injury::factory()->forPatient($patient)->create([
        'status' => 'active',
        'injury_date' => '2026-01-01',
        'end_date' => null,
    ]);
    WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $user->id,
        'session_date' => '2026-03-01',
    ]);

    $this->actingAs($user);

    $page = Livewire::test(Analysis::class)
        ->assertSee('Mid-treatment, nothing booked')
        ->assertSee('Appointments by status')
        ->assertSee('No-show rate by weekday and hour')
        ->assertSee('Booking lead time')
        ->assertSeeHtml('analytics-row-book')
        // Encrypted ids are random per call, so assert the profile route itself.
        ->assertSeeHtml('physio-dashboard/patients/profile?patient_id=')
        // Item 1: the card labels the page now uses.
        ->assertSee('Sessions completed')
        ->assertSee('Appointments held')
        // Items 5 and 6: the reference panels.
        ->assertSee('Exercise library usage')
        ->assertSee('Body areas of new cases')
        // Item 2: the duplicate list is gone and its Export moved.
        ->assertDontSee('Inactive patients')
        ->assertSeeHtml('exports/unbooked-patients')
        // Item 3: trimmed off the completion card.
        ->assertDontSee('currently active')
        // Cut in Block D.
        ->assertDontSee('Case severity')
        ->assertDontSee('Appointment status</h2>')
        ->instance();

    expect($page->resolvedUnbookedPatients()['flagged_count'] ?? null)->toBe(1);
});

/*
 * Starter now grants the mid-treatment list and busiest days, so the metrics
 * it still does not grant are asserted here. A plan granting nothing is the
 * stronger check for the list itself.
 */
it('locks the metrics the starter plan does not grant', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => SubscriptionPlan::factory()->create([
            'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
        ])->id,
    ]);

    $this->actingAs($user);

    $page = Livewire::test(Analysis::class)
        ->assertSee('Mid-treatment, nothing booked')
        // Omitted outright rather than shown as a locked zero state.
        ->assertDontSee('Exercise library usage')
        ->assertDontSee('Body areas of new cases')
        ->assertDontSee('For reference')
        // Ungated, so every plan keeps the appointments chart.
        ->assertSee('Appointments by status')
        ->instance();

    $payload = $page->resolvedChartPayload();

    expect($payload['locked']['noShowBySlot'] ?? null)->toBeTrue()
        ->and($payload['locked']['bookingLeadTime'] ?? null)->toBeTrue()
        ->and($payload['locked']['peakHours'] ?? null)->toBeTrue()
        // Granted on Starter, together, because the key insight needs both.
        ->and($payload['locked']['busiestDays'] ?? null)->toBeFalse()
        ->and($page->resolvedExerciseUsage())->toBeNull()
        ->and($page->resolvedBodyAreas())->toBeNull()
        ->and($page->resolvedClinicalPainChange())->toBeNull();
});

it('locks the mid-treatment list on a plan that grants no metrics', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => SubscriptionPlan::factory()->create([
            'features' => SubscriptionPlanFeatureCatalog::defaultFeatures(),
        ])->id,
    ]);

    $this->actingAs($user);

    $page = Livewire::test(Analysis::class)
        ->assertDontSee('Mid-treatment, nothing booked')
        ->instance();

    expect($page->resolvedUnbookedPatients())->toBeNull();
});

// ── Exercise library usage ───────────────────────────────────────────────────

/**
 * A prescription: one exercise on one session, on a case owned by $caseOwner.
 */
function newMetricsPrescribe(
    Exercise $exercise,
    Injury $case,
    string $sessionDate,
    ?int $loggedBy = null,
): void {
    $session = WorkoutSession::factory()->create([
        'injury_id' => $case->id,
        'therapist_id' => $loggedBy ?? $case->therapist_id,
        'session_date' => $sessionDate,
    ]);

    SessionExercise::factory()->create([
        'session_id' => $session->id,
        'exercise_id' => $exercise->id,
    ]);
}

function newMetricsExercise(string $name, ?string $bodyArea = 'knee'): Exercise
{
    return Exercise::query()->create([
        'user_id' => User::factory()->therapist()->create()->id,
        'name' => $name,
        'target_munscle' => 'quads',
        'body_area' => $bodyArea,
        'difficulety_klevel' => 'beginner',
        'is_active' => true,
        'is_default' => false,
    ]);
}

it('ranks exercises by prescriptions and counts distinct patients', function (): void {
    $squat = newMetricsExercise('Wall squat');
    $bridge = newMetricsExercise('Glute bridge');

    $secondPatient = Patient::factory()->create(['therapist_id' => $this->therapist->id]);

    $caseA = Injury::factory()->forPatient($this->patient)->create(['status' => 'active', 'injury_date' => '2026-01-01']);
    $caseB = Injury::factory()->forPatient($secondPatient)->create(['status' => 'active', 'injury_date' => '2026-01-01']);

    // Wall squat: 3 prescriptions across 2 patients.
    newMetricsPrescribe($squat, $caseA, '2026-06-02');
    newMetricsPrescribe($squat, $caseA, '2026-06-09');
    newMetricsPrescribe($squat, $caseB, '2026-06-10');
    // Glute bridge: 1 prescription, 1 patient.
    newMetricsPrescribe($bridge, $caseA, '2026-06-11');

    $result = $this->service->getExerciseUsage(newMetricsFilter($this->therapist));

    expect($result['has_data'])->toBeTrue()
        ->and($result['total_prescriptions'])->toBe(4)
        ->and($result['rows'][0]['name'])->toBe('Wall squat')
        ->and($result['rows'][0]['times_prescribed'])->toBe(3)
        ->and($result['rows'][0]['patients'])->toBe(2)
        // Longest bar is full width; the rest are relative to it.
        ->and($result['rows'][0]['share'])->toBe(100)
        ->and($result['rows'][1]['name'])->toBe('Glute bridge')
        ->and($result['rows'][1]['times_prescribed'])->toBe(1)
        ->and($result['rows'][1]['patients'])->toBe(1)
        ->and($result['rows'][1]['share'])->toBe(33);
});

it('scopes exercise usage to the therapist own cases', function (): void {
    $mine = newMetricsExercise('Mine');
    $theirs = newMetricsExercise('Theirs');

    $otherTherapist = User::factory()->therapist()->create();
    $otherPatient = Patient::factory()->create(['therapist_id' => $otherTherapist->id]);

    $myCase = Injury::factory()->forPatient($this->patient)->create(['status' => 'active', 'injury_date' => '2026-01-01']);
    $theirCase = Injury::factory()->forPatient($otherPatient)->create(['status' => 'active', 'injury_date' => '2026-01-01']);

    newMetricsPrescribe($mine, $myCase, '2026-06-02');
    newMetricsPrescribe($theirs, $theirCase, '2026-06-02');
    // Logged by me, but on their case: case ownership decides, so it stays out.
    newMetricsPrescribe($theirs, $theirCase, '2026-06-03', (int) $this->therapist->id);

    $result = $this->service->getExerciseUsage(newMetricsFilter($this->therapist));

    expect(array_column($result['rows'], 'name'))->toBe(['Mine']);
});

it('buckets exercise usage by session date, not case date', function (): void {
    $exercise = newMetricsExercise('Heel slide');
    $case = Injury::factory()->forPatient($this->patient)->create(['status' => 'active', 'injury_date' => '2026-01-01']);

    newMetricsPrescribe($exercise, $case, '2026-06-10');
    newMetricsPrescribe($exercise, $case, '2026-05-10');

    $inJune = $this->service->getExerciseUsage(newMetricsFilter($this->therapist));
    $inMay = $this->service->getExerciseUsage(newMetricsFilter($this->therapist, '2026-05-01', '2026-05-31'));

    expect($inJune['rows'][0]['times_prescribed'])->toBe(1)
        ->and($inMay['rows'][0]['times_prescribed'])->toBe(1);
});

it('returns no exercise usage when nothing was prescribed in the period', function (): void {
    expect($this->service->getExerciseUsage(newMetricsFilter($this->therapist)))
        ->toMatchArray(['has_data' => false, 'rows' => [], 'total_prescriptions' => 0]);
});

// ── Body areas treated ───────────────────────────────────────────────────────

it('groups body areas case-insensitively and title-cases them for display', function (): void {
    foreach (['Knee', 'knee', 'knee ', ' KNEE'] as $spelling) {
        Injury::factory()->forPatient($this->patient)->create([
            'status' => 'active',
            'injury_date' => '2026-06-05',
            'body_area' => $spelling,
        ]);
    }

    Injury::factory()->forPatient($this->patient)->create([
        'status' => 'active',
        'injury_date' => '2026-06-06',
        'body_area' => 'shoulder',
    ]);

    $result = $this->service->getBodyAreas(newMetricsFilter($this->therapist));

    expect($result['has_data'])->toBeTrue()
        ->and($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0])->toMatchArray(['body_area' => 'Knee', 'count' => 4, 'share' => 100])
        ->and($result['rows'][1])->toMatchArray(['body_area' => 'Shoulder', 'count' => 1])
        ->and($result['total_cases'])->toBe(5);
});

it('scopes body areas to the therapist own cases and excludes unlinked patients', function (): void {
    $otherTherapist = User::factory()->therapist()->create();
    $otherPatient = Patient::factory()->create(['therapist_id' => $otherTherapist->id]);

    Injury::factory()->forPatient($this->patient)->create([
        'status' => 'active', 'injury_date' => '2026-06-05', 'body_area' => 'knee',
    ]);
    Injury::factory()->forPatient($otherPatient)->create([
        'status' => 'active', 'injury_date' => '2026-06-05', 'body_area' => 'ankle',
    ]);

    // Soft-deleted patient link: their case drops out of the analytics join.
    $unlinked = Patient::factory()->create(['therapist_id' => $this->therapist->id]);
    Injury::factory()->forPatient($unlinked)->create([
        'status' => 'active', 'injury_date' => '2026-06-05', 'body_area' => 'elbow',
    ]);
    $unlinked->delete();

    $result = $this->service->getBodyAreas(newMetricsFilter($this->therapist));

    expect(array_column($result['rows'], 'body_area'))->toBe(['Knee']);
});

it('ignores cases with a blank body area and cases opened outside the period', function (): void {
    foreach ([null, '', '   '] as $blank) {
        Injury::factory()->forPatient($this->patient)->create([
            'status' => 'active', 'injury_date' => '2026-06-05', 'body_area' => $blank,
        ]);
    }

    Injury::factory()->forPatient($this->patient)->create([
        'status' => 'active', 'injury_date' => '2026-05-05', 'body_area' => 'hip',
    ]);

    expect($this->service->getBodyAreas(newMetricsFilter($this->therapist)))
        ->toMatchArray(['has_data' => false, 'rows' => [], 'total_cases' => 0]);
});

// ── Completed sessions vs appointments held ──────────────────────────────────

it('counts auto-closed sessions as completed sessions', function (): void {
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-02', 'status' => 'completed']);
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-03', 'status' => 'completed']);
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-04', 'status' => 'scheduled']);
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-05', 'status' => 'cancelled']);
    newMetricsAppointment($this->therapist, $this->patient, ['date' => '2026-06-06', 'status' => 'missed']);

    $cards = $this->service->getStatCards(newMetricsFilter($this->therapist));
    $byStatus = $this->service->getAppointmentsByStatus(newMetricsFilter($this->therapist));

    // Held also includes the past scheduled row; completed sessions include
    // both therapist-completed and auto-closed completed rows.
    expect($cards['sessions_completed'])->toBe(2)
        ->and($cards['sessions_in_period'])->toBe(3)
        ->and($byStatus['totals']['completed'])->toBe($cards['sessions_completed'])
        ->and(array_keys($byStatus['totals']))->toBe(['completed', 'missed', 'cancelled', 'total']);
});
