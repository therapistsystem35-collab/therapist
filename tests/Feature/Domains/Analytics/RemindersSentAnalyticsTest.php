<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * An appointment on $appointmentDate with a `reminder.sent` audit row written
 * at $sentAt (the audit timestamp deliberately differs from the appointment date).
 */
function reminderSentFor(User $therapist, string $appointmentDate, string $sentAt): AppointmentSchedule
{
    $appointment = AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => Patient::factory()->create(['therapist_id' => $therapist->id])->id,
        'date' => $appointmentDate,
        'time' => '10:00:00',
        'status' => 'scheduled',
    ]);

    DB::table('audit_logs')->insert([
        'user_id' => null,
        'action' => 'reminder.sent',
        'entity_type' => AppointmentSchedule::class,
        'entity_id' => $appointment->id,
        'old_values' => null,
        'new_values' => json_encode(['channel' => 'whatsapp']),
        'created_at' => $sentAt,
        'updated_at' => $sentAt,
    ]);

    return $appointment;
}

function remindersFilter(User $therapist, string $from, string $to): AnalyticsFilterData
{
    return new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse($from)->startOfDay(),
        Carbon::parse($to)->endOfDay(),
    );
}

/**
 * @param  array<string, mixed>  $features
 */
function remindersTherapistOnPlan(array $features): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => $features]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user;
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-30 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('buckets a reminder on the appointment date, not the day it was sent', function (): void {
    $therapist = User::factory()->therapist()->create();
    // Sent Monday 8 June for a Thursday 11 June appointment.
    reminderSentFor($therapist, '2026-06-11', '2026-06-08 09:00:00');

    $series = app(AnalyticsService::class)->getRemindersSentSeries(
        remindersFilter($therapist, '2026-06-01', '2026-06-30'),
    );

    $byLabel = array_combine($series['labels'], $series['sent']);

    expect($series['has_data'])->toBeTrue()
        ->and($byLabel['Jun 11'])->toBe(1)
        ->and($byLabel['Jun 08'])->toBe(0);
});

it('excludes reminders for appointments outside the period even if sent inside it', function (): void {
    $therapist = User::factory()->therapist()->create();
    reminderSentFor($therapist, '2026-07-02', '2026-06-29 09:00:00');

    $stat = app(AnalyticsService::class)->getRemindersSentStat(
        remindersFilter($therapist, '2026-06-01', '2026-06-30'),
    );

    expect($stat['count'])->toBe(0);
});

it('uses daily buckets up to 31 days and monthly buckets beyond', function (): void {
    $therapist = User::factory()->therapist()->create();
    reminderSentFor($therapist, '2026-05-20', '2026-05-19 09:00:00');

    $service = app(AnalyticsService::class);

    $daily = $service->getRemindersSentSeries(remindersFilter($therapist, '2026-05-01', '2026-05-31')); // 31 days
    $monthly = $service->getRemindersSentSeries(remindersFilter($therapist, '2026-05-01', '2026-06-01')); // 32 days

    expect($daily['labels'])->toContain('May 20')
        // Same trailing-bucket trim as booked vs completed: one bucket past the last data point.
        ->and($monthly['labels'])->toBe(['May 2026', 'Jun 2026'])
        ->and($monthly['sent'])->toBe([1, 0]);
});

it('only counts reminders for the therapist own appointments', function (): void {
    $mine = User::factory()->therapist()->create();
    $other = User::factory()->therapist()->create();

    reminderSentFor($mine, '2026-06-10', '2026-06-09 09:00:00');
    reminderSentFor($other, '2026-06-10', '2026-06-09 09:00:00');
    reminderSentFor($other, '2026-06-12', '2026-06-11 09:00:00');

    $stat = app(AnalyticsService::class)->getRemindersSentStat(remindersFilter($mine, '2026-06-01', '2026-06-30'));

    expect($stat['count'])->toBe(1);
});

it('gives the stat card an equal-length previous-period delta', function (): void {
    $therapist = User::factory()->therapist()->create();
    reminderSentFor($therapist, '2026-06-10', '2026-06-09 09:00:00');
    reminderSentFor($therapist, '2026-06-12', '2026-06-11 09:00:00');
    reminderSentFor($therapist, '2026-05-20', '2026-05-19 09:00:00');

    $stat = app(AnalyticsService::class)->getRemindersSentStat(remindersFilter($therapist, '2026-06-01', '2026-06-30'));

    expect($stat['count'])->toBe(2)
        ->and($stat['trend'])->toBe('+1')
        ->and($stat['trend_up'])->toBeTrue();
});

it('grants reminders_sent on the seeded Basic plan and not on Starter', function (): void {
    expect(SubscriptionPlanFeatureCatalog::basicFeatures()['analytics_metrics'])->toContain('reminders_sent')
        ->and(SubscriptionPlanFeatureCatalog::starterFeatures()['analytics_metrics'])->not->toContain('reminders_sent')
        ->and(SubscriptionPlanFeatureCatalog::analyticsMetricKeys())->toContain('reminders_sent');
});

it('shows the Reminders sent card and chart only when the plan grants it', function (): void {
    $basic = remindersTherapistOnPlan(SubscriptionPlanFeatureCatalog::basicFeatures());
    reminderSentFor($basic, now()->startOfMonth()->addDays(2)->toDateString(), now()->startOfMonth()->toDateTimeString());

    $this->actingAs($basic);
    $basicPage = Livewire::test(Analysis::class)
        ->assertSee('Reminders sent')
        ->assertSee('Delivery to the patient')
        ->assertSeeHtml('id="chart-reminders-sent"')
        ->instance();

    expect($basicPage->resolvedRemindersSent()['count'] ?? null)->toBe(1)
        ->and($basicPage->resolvedChartPayload()['locked']['remindersSent'] ?? null)->toBeFalse();

    $starter = remindersTherapistOnPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($starter);
    $starterPage = Livewire::test(Analysis::class)
        ->assertDontSee('Reminders sent')
        ->assertDontSeeHtml('id="chart-reminders-sent"')
        ->instance();

    expect($starterPage->resolvedRemindersSent())->toBeNull()
        ->and($starterPage->resolvedChartPayload()['remindersSent'] ?? null)->toBe(['has_data' => false])
        ->and($starterPage->resolvedChartPayload()['locked']['remindersSent'] ?? null)->toBeTrue();
});
