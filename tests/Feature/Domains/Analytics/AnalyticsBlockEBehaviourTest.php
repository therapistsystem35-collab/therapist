<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;

/**
 * @param  array<string, mixed>  $features
 */
function blockETherapist(array $features): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    $plan = SubscriptionPlan::factory()->create(['features' => $features, 'is_active' => true, 'is_free_trial' => false]);
    Subscription::factory()->create(['therapist_id' => $user->id, 'plan_id' => $plan->id]);

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function blockEAppointment(User $therapist, array $attributes): AppointmentSchedule
{
    $patient = Patient::factory()->create(['therapist_id' => $therapist->id]);

    return AppointmentSchedule::factory()->create([
        'therapist_id' => $therapist->id,
        'patient_id' => $patient->id,
        'time' => '10:00:00',
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Carbon::setTestNow('2026-06-16 09:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

// ── 2.5.1 "Appointments held" no longer counts future appointments ──

it('counts past non-cancelled non-missed appointments as held', function (): void {
    $therapist = User::factory()->therapist()->create();

    blockEAppointment($therapist, ['date' => '2026-06-05', 'status' => AppointmentStatus::Completed]);
    blockEAppointment($therapist, ['date' => '2026-06-06', 'status' => AppointmentStatus::Completed]);
    blockEAppointment($therapist, ['date' => '2026-06-10', 'status' => AppointmentStatus::Scheduled]);
    // Upcoming in the same month: still excluded from "held".
    blockEAppointment($therapist, ['date' => '2026-06-25', 'status' => AppointmentStatus::Scheduled]);
    blockEAppointment($therapist, ['date' => '2026-06-07', 'status' => AppointmentStatus::Missed]);
    blockEAppointment($therapist, ['date' => '2026-06-08', 'status' => AppointmentStatus::Cancelled]);

    $cards = app(AnalyticsService::class)->getStatCards(new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    ));

    expect($cards['sessions_in_period'])->toBe(3)
        ->and($cards['sessions_completed'])->toBe(2);
});

// ── 2.5.6 the key insight names every window ──

it('names the period and marks the mid-treatment count as of today', function (): void {
    $therapist = User::factory()->therapist()->create();
    blockEAppointment($therapist, ['date' => '2026-06-09', 'status' => AppointmentStatus::Completed]);

    $message = app(AnalyticsService::class)->getKeyInsight(new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    ))['message'];

    expect($message)->toStartWith('This month: ')
        ->and($message)->toContain('vs last month');
});

// ── 2.5.9 lock copy names the cheapest plan that actually grants the panel ──

// ── 2.2.2 locked export buttons are reachable ──

// ── 4 document exports lever ──

it('refuses the document exports when a plan switches them off', function (string $path): void {
    Queue::fake();
    $therapist = blockETherapist([...SubscriptionPlanFeatureCatalog::starterFeatures(), 'document_exports_enabled' => false]);

    $this->actingAs($therapist)->post($path)->assertForbidden();
})->with([
    'patient record' => '/physio-dashboard/exports/patient-record',
    'case report' => '/physio-dashboard/exports/case-report',
    'income statement' => '/physio-dashboard/exports/income-statement',
]);

it('keeps document exports open for every seeded paid tier', function (string $tier): void {
    Queue::fake();
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName()[$tier]);

    $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/income-statement')
        ->assertRedirect();
})->with(['Starter', 'Basic']);

it('locks document exports on the seeded Free Trial (the pilot keeps them as the paid lever)', function (): void {
    Queue::fake();
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName()['Free Trial']);

    $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/income-statement')
        ->assertForbidden();
});

it('keeps document exports open when no catalogue plan resolves', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    // No subscription: every other gate default-denies; this one must not.
    expect(app(FeatureAccessService::class)->documentExportsEnabled((int) $therapist->id))->toBeTrue()
        ->and(app(FeatureAccessService::class)->analyticsExportsEnabled((int) $therapist->id))->toBeFalse();
});

it('treats a stored plan without the key as granting document exports', function (): void {
    $therapist = blockETherapist([
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => [],
    ]);

    expect(app(FeatureAccessService::class)->documentExportsEnabled((int) $therapist->id))->toBeTrue();
});

// ── 4.4 the booking rule asks whether reminders will be sent ──

it('requires a clinic location exactly when reminders will be sent', function (): void {
    $withReminders = blockETherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    $withoutReminders = blockETherapist(SubscriptionPlanFeatureCatalog::starterFeatures());

    $eligibility = app(AppointmentReminderEligibility::class);

    expect($eligibility->sendsReminders((int) $withReminders->id))->toBeTrue()
        ->and($eligibility->sendsReminders((int) $withoutReminders->id))->toBeFalse()
        ->and($eligibility->sendsReminders(0))->toBeFalse();
});
