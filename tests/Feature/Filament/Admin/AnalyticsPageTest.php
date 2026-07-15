<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

it('exports admin analytics as a CSV download', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $component = Livewire::test(Analytics::class);
    $response = $component->instance()->exportCsv();

    expect($response)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->headers->get('content-type'))->toContain('text/csv');
});
