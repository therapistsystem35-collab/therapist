<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Services\AnalyticsService;
use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Enums\AppointmentStatusSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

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

    blockEAppointment($therapist, ['date' => '2026-06-05', 'status' => AppointmentStatus::Completed, 'status_source' => AppointmentStatusSource::Therapist]);
    blockEAppointment($therapist, ['date' => '2026-06-06', 'status' => AppointmentStatus::Completed, 'status_source' => AppointmentStatusSource::System]);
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
        ->and($cards['sessions_completed'])->toBe(1);
});

// ── 2.5.6 the key insight names every window ──

it('names the period and marks the mid-treatment count as of today', function (): void {
    $therapist = User::factory()->therapist()->create();
    blockEAppointment($therapist, ['date' => '2026-06-09', 'status' => AppointmentStatus::Completed, 'status_source' => AppointmentStatusSource::Therapist]);

    $message = app(AnalyticsService::class)->getKeyInsight(new AnalyticsFilterData(
        (int) $therapist->id,
        Carbon::parse('2026-06-01')->startOfDay(),
        Carbon::parse('2026-06-30')->endOfDay(),
    ))['message'];

    expect($message)->toStartWith('This month: ')
        ->and($message)->toContain('vs last month');
});

// ── 2.5.9 lock copy names the cheapest plan that actually grants the panel ──

it('names the cheapest active plan that grants a locked panel', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Clinic Pro',
        'price' => 90,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
    SubscriptionPlan::factory()->create([
        'name' => 'Growth',
        'price' => 45,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);
    // A free trial grants everything but cannot be bought: never named.
    SubscriptionPlan::factory()->create([
        'name' => 'Trial Everything',
        'price' => 0,
        'is_active' => true,
        'is_free_trial' => true,
        'features' => SubscriptionPlanFeatureCatalog::freeTrialFeatures(),
    ]);

    $therapist = blockETherapist(['automation_enabled' => false, 'analytics_exports_enabled' => false, 'analytics_metrics' => ['stat_cards']]);
    $this->actingAs($therapist);

    $page = Livewire::test(Analysis::class);

    expect($page->instance()->upgradePlanFor('session_peak_hours'))->toBe('Growth')
        ->and($page->instance()->exportsUpgradePlan())->toBe('Growth');

    $page->assertSee('Available on Growth plan')->assertDontSee('Available on Basic plan');
});

it('says a panel is not included when no purchasable plan grants it', function (): void {
    $therapist = blockETherapist(['automation_enabled' => false, 'analytics_exports_enabled' => false, 'analytics_metrics' => ['stat_cards']]);
    $this->actingAs($therapist);

    expect(Livewire::test(Analysis::class)->instance()->upgradePlanFor('no_show_by_slot'))->toBeNull();

    Livewire::test(Analysis::class)->assertSee('Not included in your plan');
});

// ── 2.2.2 locked export buttons are reachable ──

it('renders locked exports as focusable buttons that explain the lock', function (): void {
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($therapist);

    $html = Livewire::test(Analysis::class)->html();

    expect($html)->toContain('aria-disabled="true"')
        ->and($html)->toContain('aria-describedby="analytics-export-pdf-lock"')
        ->and($html)->toContain('id="analytics-export-pdf-lock"')
        // A native `disabled` would drop it from the tab order.
        ->and($html)->not->toMatch('/<button[^>]*analytics-export-btn--locked[^>]*\sdisabled[\s>]/');
});

// ── 2.6 one-time note about confirming appointments ──

it('shows the confirmation note until the therapist dismisses it, on every device', function (): void {
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    $this->actingAs($therapist);

    Livewire::test(Analysis::class)
        ->assertSet('showConfirmationNote', true)
        ->assertSee('Appointments now need confirming')
        ->call('dismissConfirmationNote')
        ->assertSet('showConfirmationNote', false);

    expect($therapist->therapistProfile->fresh()->analytics_confirmation_note_dismissed_at)->not->toBeNull();

    // Persisted per therapist, not per browser: a fresh page stays dismissed.
    Livewire::test(Analysis::class)
        ->assertSet('showConfirmationNote', false)
        ->assertDontSee('Appointments now need confirming');
});

it('never shows the confirmation note once the therapist has confirmed a completion', function (): void {
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    blockEAppointment($therapist, ['date' => '2026-06-05', 'status' => AppointmentStatus::Completed, 'status_source' => AppointmentStatusSource::Therapist]);
    $this->actingAs($therapist);

    Livewire::test(Analysis::class)->assertSet('showConfirmationNote', false);
});

it('keeps showing the note while every completion is only auto-closed', function (): void {
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::basicFeatures());
    blockEAppointment($therapist, ['date' => '2026-06-05', 'status' => AppointmentStatus::Completed, 'status_source' => AppointmentStatusSource::System]);
    $this->actingAs($therapist);

    Livewire::test(Analysis::class)->assertSet('showConfirmationNote', true);
});

// ── 4 document exports lever ──

it('refuses the six document exports when a plan switches them off', function (string $path): void {
    Queue::fake();
    $therapist = blockETherapist([...SubscriptionPlanFeatureCatalog::starterFeatures(), 'document_exports_enabled' => false]);

    $this->actingAs($therapist)->post($path)->assertForbidden();
})->with([
    'appointments day' => '/physio-dashboard/exports/appointments/day',
    'appointments week' => '/physio-dashboard/exports/appointments/week',
    'appointments month' => '/physio-dashboard/exports/appointments/month',
    'income statement' => '/physio-dashboard/exports/income-statement',
]);

it('keeps document exports open for every seeded tier', function (string $tier): void {
    Queue::fake();
    $therapist = blockETherapist(SubscriptionPlanFeatureCatalog::seededPlanFeaturesByName()[$tier]);

    $this->actingAs($therapist)
        ->post('/physio-dashboard/exports/appointments/day')
        ->assertRedirect();
})->with(['Free Trial', 'Starter', 'Basic']);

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
