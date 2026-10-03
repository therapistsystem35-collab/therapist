<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Repositories\AnalyticsRepository;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * @return array{0: User, 1: SubscriptionPlan}
 */
function analysisFeatureGatingTherapistWithPlan(array $features): array
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => $features,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    return [$user, $plan];
}

function analysisFeatureGatingMetricCacheKey(User $user, string $metric): string
{
    return AnalyticsRepository::metricCacheKey(
        (int) $user->id,
        $metric,
        now()->copy()->startOfMonth(),
        now()->copy()->endOfMonth(),
    );
}

it('locks the chart panels the starter plan does not grant and omits the rest', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    // The lock names a real purchasable plan that grants the panel, so one
    // has to exist for the hint to resolve to a name.
    SubscriptionPlan::factory()->create([
        'name' => SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME,
        'price' => 30,
        'is_active' => true,
        'is_free_trial' => false,
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    // Cases opened vs closed, peak hours, no-show, lead time, pain change.
    // Busiest days is granted on Starter (with the mid-treatment list).
    expect(substr_count($html, 'class="analytics-feature-lock"'))->toBe(5)
        ->and($html)->toContain('Peak appointment hours')
        ->and($html)->toContain('Cases opened vs closed')
        ->and($html)->toContain('No-show rate by weekday and hour')
        ->and($html)->toContain('Booking lead time')
        ->and($html)->toContain('Pain relief vs lasting change')
        // The lock names the plan that grants it, read from the catalogue.
        ->and($html)->toContain('Available on '.SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME.' plan')
        // Granted on Starter.
        ->and($html)->toContain('Case completion rate')
        ->and($html)->toContain('Busiest days of the week')
        ->and($html)->toContain('Mid-treatment, nothing booked')
        ->and($html)->toContain('Appointments by status')
        // Reference panels are omitted, not locked.
        ->and($html)->not->toContain('Exercise library usage')
        ->and($html)->not->toContain('Body areas of new cases')
        ->and($html)->not->toContain('For reference')
        // Cut in Block D.
        ->and($html)->not->toContain('Inactive patients')
        ->and($html)->not->toContain('Case severity')
        ->and($html)->not->toContain('Appointments booked vs completed');
});

it('does not serialize locked analytics datasets for Starter therapists, even after a forged refresh', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($user);

    $component = Livewire::test(Analysis::class)
        ->assertSet('metricAccess.session_peak_hours', false)
        ->assertSet('metricAccess.case_opened_closed', false)
        ->assertSet('metricAccess.exercise_library_usage', false)
        ->assertSet('metricAccess.case_body_areas', false)
        ->assertSet('metricAccess.clinical_pain_change', false)
        // Granted on Starter, paired with the mid-treatment list.
        ->assertSet('metricAccess.session_busiest_days', true)
        ->assertSet('metricAccess.unbooked_patients_list', true);

    $page = $component->instance();
    $payload = $page->resolvedChartPayload();

    expect($page->resolvedExerciseUsage())->toBeNull()
        ->and($page->resolvedBodyAreas())->toBeNull()
        ->and($page->resolvedClinicalPainChange())->toBeNull()
        ->and($page->resolvedStatCards())->toBeArray()->not->toBeEmpty()
        ->and($page->resolvedCaseCompletionRate())->toBeArray()->not->toBeEmpty()
        ->and($payload['locked']['peakHours'] ?? null)->toBeTrue()
        ->and($payload['locked']['busiestDays'] ?? null)->toBeFalse()
        ->and($payload['locked']['casesOpenedVsClosed'] ?? null)->toBeTrue()
        ->and($payload['locked']['noShowBySlot'] ?? null)->toBeTrue()
        ->and($payload['locked']['bookingLeadTime'] ?? null)->toBeTrue()
        // Ungated on every plan.
        ->and($payload['appointmentsByStatus']['has_data'] ?? null)->not->toBeNull();

    $component
        ->call('loadAnalytics')
        ->assertSet('metricAccess.session_peak_hours', false)
        ->assertSet('metricAccess.case_opened_closed', false)
        ->assertSet('metricAccess.clinical_pain_change', false);

    expect($component->instance()->resolvedClinicalPainChange())->toBeNull();
});

it('renders every analytics panel without locked states on the basic plan', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    expect(substr_count($html, 'class="analytics-feature-lock"'))->toBe(0)
        ->and($html)->toContain('Peak appointment hours')
        ->and($html)->toContain('Busiest days of the week')
        ->and($html)->toContain('Cases opened vs closed')
        ->and($html)->toContain('Mid-treatment, nothing booked')
        ->and($html)->toContain('No-show rate by weekday and hour')
        ->and($html)->toContain('Booking lead time')
        ->and($html)->toContain('Exercise library usage')
        ->and($html)->toContain('Body areas of new cases')
        ->and($html)->toContain('Pain relief vs lasting change')
        ->and($html)->toContain('Sessions completed')
        ->and($html)->toContain('Appointments held')
        ->and($html)->toContain('Active patients')
        ->and($html)->not->toContain('Total patients')
        ->and($html)->not->toContain('Inactive patients');
});

it('populates summary props and the deferred chart pack for Basic therapists and warms newly available metric caches', function (): void {
    Carbon::setTestNow('2026-06-16 12:00:00');

    [$user, $plan] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->assertSet('metricAccess.session_peak_hours', false);

    expect(Cache::has(analysisFeatureGatingMetricCacheKey($user, 'peak-hours')))->toBeFalse();

    $basicPlan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::query()
        ->where('therapist_id', $user->id)
        ->where('plan_id', $plan->id)
        ->update(['plan_id' => $basicPlan->id]);

    $component = Livewire::test(Analysis::class);
    $page = $component->instance();

    expect($page->resolvedStatCards())->toBeArray()->not->toBeEmpty()
        ->and($page->resolvedCaseCompletionRate())->toBeArray()->not->toBeEmpty()
        ->and($page->resolvedExerciseUsage())->toBeArray()
        ->and($page->resolvedBodyAreas())->toBeArray()
        ->and($component->get('chartsLoaded'))->toBeTrue();

    $payload = $page->resolvedChartPayload();
    foreach ([
        'appointmentsByStatus',
        'casesOpenedVsClosed',
        'peakHours',
        'busiestDays',
        'noShowBySlot',
        'bookingLeadTime',
    ] as $key) {
        expect($payload[$key] ?? null)->toBeArray()->not->toBeEmpty();
        expect($payload['locked'][$key] ?? false)->toBeFalse();
    }

    expect(Cache::has(analysisFeatureGatingMetricCacheKey($user, 'peak-hours')))->toBeTrue();

    Carbon::setTestNow();
});

it('keeps chart series off the Livewire snapshot (request bag + one-shot JSON)', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

    $this->actingAs($user);

    $component = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->assertSet('chartsLoaded', true);

    $page = $component->instance();

    expect($page->resolvedChartPayload())->toBeArray()
        ->and($page->resolvedChartPayload()['appointmentsByStatus'] ?? null)->toBeArray()
        ->and(property_exists($page, 'chartPayload'))->toBeFalse()
        ->and(property_exists($page, 'statCards'))->toBeFalse()
        ->and(property_exists($page, 'unbookedPatients'))->toBeFalse()
        ->and(property_exists($page, 'exerciseUsage'))->toBeFalse()
        ->and(property_exists($page, 'bodyAreas'))->toBeFalse()
        ->and(property_exists($page, 'peakHours'))->toBeFalse()
        ->and(property_exists($page, 'busiestDays'))->toBeFalse()
        ->and(property_exists($page, 'appointmentStatus'))->toBeFalse()
        ->and(property_exists($page, 'noShowBySlot'))->toBeFalse();
});

it('disables analytics export buttons in the header for starter-plan therapists', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->assertSee('Export PDF')
        ->assertSee('Export Excel')
        ->assertSeeHtml('analytics-export-btn--locked');
});

it('forbids all three analytics export routes for starter-plan therapists', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/analytics/pdf', ['period' => 'monthly'])
        ->assertForbidden();

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/analytics/xlsx', ['period' => 'monthly'])
        ->assertForbidden();

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/unbooked-patients')
        ->assertForbidden();
});

/*
 * The mid-treatment export's entire payload is one gated panel, so the exports
 * flag alone must not open it — otherwise an admin-editable combination lets a
 * plan download a named-patient list the page refuses to show it.
 */
it('forbids the mid-treatment export when exports are on but the metric is not granted', function (): void {
    Queue::fake();

    [$user] = analysisFeatureGatingTherapistWithPlan([
        ...SubscriptionPlanFeatureCatalog::defaultFeatures(),
        'analytics_exports_enabled' => true,
    ]);

    // The bundled analytics exports stay allowed: they omit the gated section.
    $this->actingAs($user)
        ->post('/physio-dashboard/exports/analytics/xlsx', ['period' => 'monthly'])
        ->assertRedirect();

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/unbooked-patients')
        ->assertForbidden();
});

it('allows all three analytics export routes for basic-plan therapists', function (): void {
    Queue::fake();

    Carbon::setTestNow('2026-06-16');

    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/analytics/pdf', ['period' => 'monthly'])
        ->assertRedirect();

    PhysioExportRequest::query()->update(['status' => TherapistExportStatus::Ready]);

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/analytics/xlsx', ['period' => 'monthly'])
        ->assertRedirect();

    PhysioExportRequest::query()->update(['status' => TherapistExportStatus::Ready]);

    $this->actingAs($user)
        ->post('/physio-dashboard/exports/unbooked-patients')
        ->assertRedirect();

    Queue::assertPushed(GeneratePhysioExportJob::class, 3);

    Carbon::setTestNow();
});
