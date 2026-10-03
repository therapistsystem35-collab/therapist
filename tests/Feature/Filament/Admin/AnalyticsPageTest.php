<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Analytics;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('allows only admins to view analytics', function (): void {
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    $this->actingAs($therapist)->get('/admin-dashboard/analytics')->assertRedirect();
    Livewire::test(Analytics::class)->assertForbidden();
});

it('renders the step one overview and plain reminder wording', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->assertSuccessful()
        ->assertSee('Active therapists')
        ->assertSee('Paying subscriptions')
        ->assertSee('No paid revenue was recorded in this period.')
        ->assertSee('Send success rate')
        ->assertSee('Accepted by WhatsApp provider. Does not confirm the patient received it.')
        ->assertDontSee('Completed')
        ->assertDontSee('Attended');
});

it('applies trailing presets compare plan and therapist filters', function (): void {
    $admin = User::factory()->admin()->create();
    $therapist = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(['subscription_ends_at' => now()->addMonth()]);
    Subscription::factory()->create(['therapist_id' => $therapist->id, 'plan_id' => $plan->id]);
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->call('setPeriod', '90_days')
        ->set('compare', false)
        ->set('planId', (string) $plan->id)
        ->set('therapistId', (string) $therapist->id)
        ->call('applyFilters')
        ->assertSet('period', '90_days')
        ->assertSet('overviewReady', true);
});

it('rejects custom ranges longer than 24 months', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Analytics::class)
        ->call('setPeriod', 'custom')
        ->set('dateFrom', '2023-01-01')
        ->set('dateTo', '2026-01-02')
        ->call('applyFilters')
        ->assertSet('overviewReady', false)
        ->assertHasErrors('dateTo');
});

it('queues admin analytics csv with all filters', function (): void {
    Queue::fake();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $this->post('/admin-dashboard/exports/analytics', [
        'period' => '30_days',
        'compare' => true,
    ])->assertRedirect();

    Queue::assertPushed(\App\Domains\Exports\Jobs\GenerateAdminExportJob::class);
});
