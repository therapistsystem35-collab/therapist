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

    $component = Livewire::test(Analytics::class)
        ->call('setPeriod', 'weekly')
        ->assertSet('period', 'weekly');

    expect($component->instance()->resolvedSummary()['new_therapists'] ?? null)->toBe(1);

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

    $component = Livewire::test(Analytics::class)
        ->assertSee('All time')
        ->set('dateFrom', '2026-01-01')
        ->set('dateTo', '2026-01-31')
        ->call('applyFilters')
        ->assertSet('dateFrom', '2026-01-01')
        ->assertSet('dateTo', '2026-01-31');

    expect($component->instance()->resolvedSummary()['new_therapists'] ?? null)->toBe(0);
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

it('keeps chart series off the Livewire snapshot (request bag + one-shot JSON)', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $component = Livewire::test(Analytics::class)->assertSuccessful();
    $page = $component->instance();
    $payload = $page->resolvedChartPayload();

    expect($payload)->toBeArray()
        ->and($payload['therapistGrowth'] ?? null)->toBeArray()
        ->and($payload['patientGrowth'] ?? null)->toBeArray()
        ->and($payload['subscriptionBreakdown'] ?? null)->toBeArray()
        ->and($component->get('chartsLoaded'))->toBeTrue()
        ->and(property_exists($page, 'chartPayload'))->toBeFalse()
        ->and(property_exists($page, 'summary'))->toBeFalse()
        ->and(property_exists($page, 'therapistLimits'))->toBeFalse()
        ->and(property_exists($page, 'therapistGrowth'))->toBeFalse()
        ->and(property_exists($page, 'patientGrowth'))->toBeFalse()
        ->and(property_exists($page, 'subscriptionBreakdown'))->toBeFalse();
});
