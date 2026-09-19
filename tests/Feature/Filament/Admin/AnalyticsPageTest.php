<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('renders the admin analytics page for admins', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->assertSuccessful()
        ->assertSee('Platform summary')
        ->assertSee('Metrics cached for 2 minutes')
        ->assertSee('Export CSV')
        ->assertSee('Revenue analytics')
        ->assertDontSee('Total therapists')
        ->assertDontSee('Patient accounts');
});

it('returns analytics page over HTTP at admin-dashboard/analytics', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get('/admin-dashboard/analytics');

    $response->assertOk();
    $response->assertSee('admin-analytics', false);
    $response->assertSee('Platform summary', false);
});

it('forbids therapist users from the admin analytics page over HTTP', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $response = $this->actingAs($therapist)->get('/admin-dashboard/analytics');

    $response->assertRedirect();
});

it('forbids therapist users from the admin analytics Livewire page', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();
    $this->actingAs($therapist);

    Livewire::test(Analytics::class)->assertForbidden();
});

it('forbids patient users from the admin analytics page over HTTP', function (): void {
    $patient = User::factory()->patient()->create();

    $response = $this->actingAs($patient)->get('/admin-dashboard/analytics');

    $response->assertRedirect();
});

it('updates analytics data when period filter changes', function (): void {
    // Frozen to a Wednesday: `now()->subDays(2)` must land inside the same
    // Mon-Sun window as `now()` for the "weekly" period assertion below to
    // hold. Unfrozen, this test failed deterministically every Monday/Tuesday
    // (the fixture's created_at fell into the prior week's window).
    Carbon::setTestNow('2025-06-11 10:00:00');

    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();

    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create([
        'created_at' => now()->subDays(2),
    ]);

    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->call('setPeriod', 'weekly')
        ->assertSet('period', 'weekly')
        ->assertSet('summary.new_therapists', 1);

    Carbon::setTestNow();
});

it('shows revenue insufficient-data empty state when paid payments are below threshold', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $plan = SubscriptionPlan::factory()->create();
    $subscription = Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    Payment::factory()->paid()->create([
        'subscription_id' => $subscription->id,
        'amount' => 49.00,
    ]);

    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->assertSee('Insufficient payment data')
        ->assertSee('at least 5 required');
});

it('queues admin analytics csv via the export route', function (): void {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->post('/admin-dashboard/exports/analytics', ['period' => 'monthly'])
        ->assertRedirect();

    Queue::assertPushed(\App\Domains\Exports\Jobs\GenerateAdminExportJob::class);
});

it('applies a complete custom date range and labels the subscription donut as all time', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->assertSee('All time')
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-01-31')
        ->call('applyFilters')
        ->assertSet('dateFrom', '2026-01-01')
        ->assertSet('dateTo', '2026-01-31')
        ->assertSet('summary.new_therapists', 0);
});

it('rejects an incomplete custom date range and clears lying inputs', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->call('setPeriod', 'monthly')
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '')
        ->call('applyFilters')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertNotified();
});

it('clears custom dates when switching period pills', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-01-31')
        ->call('applyFilters')
        ->call('setPeriod', 'weekly')
        ->assertSet('dateFrom', '')
        ->assertSet('dateTo', '')
        ->assertSet('period', 'weekly');
});

it('keeps chart series in a single chartPayload bag instead of per-chart Livewire props', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $component = Livewire::test(Analytics::class)->assertSuccessful();

    expect($component->get('chartPayload'))->toBeArray()
        ->and($component->get('chartPayload')['therapistGrowth'] ?? null)->toBeArray()
        ->and($component->get('chartPayload')['patientGrowth'] ?? null)->toBeArray()
        ->and($component->get('chartPayload')['subscriptionBreakdown'] ?? null)->toBeArray()
        ->and($component->get('chartsLoaded'))->toBeTrue()
        ->and(property_exists($component->instance(), 'therapistGrowth'))->toBeFalse()
        ->and(property_exists($component->instance(), 'patientGrowth'))->toBeFalse()
        ->and(property_exists($component->instance(), 'subscriptionBreakdown'))->toBeFalse();
});
