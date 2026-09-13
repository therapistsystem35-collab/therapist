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
        ->assertSet('peakHours', null)
        ->assertSet('busiestDays', null)
        ->assertSet('casesOpenedVsClosed', null)
        ->assertSet('inactivePatients', null);

    expect($component->get('statCards'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('appointmentStatus'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('bodyAreas'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('caseSeverity'))->toBeArray()->not->toBeEmpty()
        ->and($component->get('caseCompletionRate'))->toBeArray()->not->toBeEmpty();

    $component
        ->call('loadAnalytics')
        ->assertSet('peakHours', null)
        ->assertSet('busiestDays', null)
        ->assertSet('casesOpenedVsClosed', null)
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

it('populates all nine analytics properties for Basic therapists and warms newly available metric caches', function (): void {
    Carbon::setTestNow('2026-06-16 12:00:00');

    [$user, $plan] = analysisFeatureGatingTherapistWithPlan(SubscriptionPlanFeatureCatalog::starterFeatures());
    $this->actingAs($user);

    Livewire::test(Analysis::class)
        ->assertSet('peakHours', null);

    expect(Cache::has(analysisFeatureGatingMetricCacheKey($user, 'peak-hours')))->toBeFalse();

    $basicPlan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::query()
        ->where('therapist_id', $user->id)
        ->where('plan_id', $plan->id)
        ->update(['plan_id' => $basicPlan->id]);

    $component = Livewire::test(Analysis::class);

    foreach ([
        'statCards',
        'appointmentStatus',
        'casesOpenedVsClosed',
        'peakHours',
        'bodyAreas',
        'caseSeverity',
        'caseCompletionRate',
        'busiestDays',
        'inactivePatients',
    ] as $property) {
        expect($component->get($property))->toBeArray()->not->toBeEmpty();
    }

    expect(Cache::has(analysisFeatureGatingMetricCacheKey($user, 'peak-hours')))->toBeTrue();

    Carbon::setTestNow();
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
