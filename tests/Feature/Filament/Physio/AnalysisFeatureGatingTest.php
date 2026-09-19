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

it('locks four starter-plan analytics widgets and keeps five allowed widgets unlocked', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    expect(substr_count($html, 'class="analytics-feature-lock"'))->toBe(4)
        ->and($html)->toContain('Peak appointment hours')
        ->and($html)->toContain('Busiest days of the week')
        ->and($html)->toContain('Cases opened vs closed')
        ->and($html)->toContain('Inactive patients')
        ->and($html)->toContain('Available on '.SubscriptionPlanFeatureCatalog::BASIC_PLAN_NAME.' plan')
        ->and($html)->toContain('Appointment status')
        ->and($html)->toContain('Body areas treated')
        ->and($html)->toContain('Case severity')
        ->and($html)->toContain('Case completion rate')
        ->and($html)->toContain('Appointments booked vs completed');
});

it('does not serialize locked analytics datasets for Starter therapists, even after a forged refresh', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());

    $this->actingAs($user);

    $component = Livewire::test(Analysis::class)
        ->assertSet('metricAccess.session_peak_hours', false)
        ->assertSet('metricAccess.session_busiest_days', false)
        ->assertSet('metricAccess.case_opened_closed', false)
        ->assertSet('metricAccess.inactive_patients_list', false)
        ->assertSet('inactivePatients', null);

    $payload = $component->get('chartPayload');

    expect($component->get('statCards'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('caseCompletionRate'))->toBeArray()->not->toBeEmpty()
        ->and($payload['locked']['peakHours'] ?? null)->toBeTrue()
        ->and($payload['locked']['busiestDays'] ?? null)->toBeTrue()
        ->and($payload['locked']['casesOpenedVsClosed'] ?? null)->toBeTrue()
        ->and($payload['locked']['appointmentStatus'] ?? null)->toBeFalse()
        ->and($payload['locked']['bodyAreas'] ?? null)->toBeFalse()
        ->and($payload['locked']['caseSeverity'] ?? null)->toBeFalse()
        ->and($payload['appointmentStatus']['has_data'] ?? null)->not->toBeNull()
        ->and($payload['bodyAreas']['has_data'] ?? null)->not->toBeNull()
        ->and($payload['caseSeverity']['has_data'] ?? null)->not->toBeNull();

    $component
        ->call('loadAnalytics')
        ->assertSet('metricAccess.session_peak_hours', false)
        ->assertSet('metricAccess.case_opened_closed', false)
        ->assertSet('inactivePatients', null);
});

it('renders all nine analytics widgets without locked states on the basic plan', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    expect(substr_count($html, 'class="analytics-feature-lock"'))->toBe(0)
        ->and($html)->toContain('Peak appointment hours')
        ->and($html)->toContain('Busiest days of the week')
        ->and($html)->toContain('Cases opened vs closed')
        ->and($html)->toContain('Inactive patients')
        ->and($html)->toContain('Sessions completed')
        ->and($html)->toContain('Active patients')
        ->and($html)->toContain('Sessions this month')
        ->and($html)->not->toContain('Total patients')
        ->and($html)->not->toContain('No-show rate');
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

    expect($component->get('statCards'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('caseCompletionRate'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('inactivePatients'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('chartsLoaded'))->toBeTrue();

    $payload = $component->get('chartPayload');
    foreach ([
        'appointmentStatus',
        'casesOpenedVsClosed',
        'peakHours',
        'bodyAreas',
        'caseSeverity',
        'busiestDays',
        'bookedVsCompleted',
    ] as $key) {
        expect($payload[$key] ?? null)->toBeArray()->not->toBeEmpty();
        expect($payload['locked'][$key] ?? false)->toBeFalse();
    }

    expect(Cache::has(analysisFeatureGatingMetricCacheKey($user, 'peak-hours')))->toBeTrue();

    Carbon::setTestNow();
});

it('keeps chart series in a single chartPayload bag instead of per-chart Livewire props', function (): void {
    [$user] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::basicFeatures());

    $this->actingAs($user);

    $component = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->assertSet('chartsLoaded', true);

    expect($component->get('chartPayload'))->toBeArray()
        ->and($component->get('chartPayload')['bookedVsCompleted'] ?? null)->toBeArray()
        ->and(property_exists($component->instance(), 'peakHours'))->toBeFalse()
        ->and(property_exists($component->instance(), 'busiestDays'))->toBeFalse()
        ->and(property_exists($component->instance(), 'appointmentStatus'))->toBeFalse()
        ->and(property_exists($component->instance(), 'bookedVsCompleted'))->toBeFalse();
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
        ->post('/physio-dashboard/exports/inactive-patients')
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
        ->post('/physio-dashboard/exports/inactive-patients')
        ->assertRedirect();

    Queue::assertPushed(GeneratePhysioExportJob::class, 3);

    Carbon::setTestNow();
});
