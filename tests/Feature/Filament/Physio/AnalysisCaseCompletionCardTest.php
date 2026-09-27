<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Analysis;
use Livewire\Livewire;

it('renders the redesigned case completion rate card with rate-first layout and trend chip', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    expect($html)->toContain('Case completion rate')
        ->and($html)->toContain('analytics-case-completion-rate-value')
        ->and($html)->toContain('Completion rate')
        ->and($html)->toContain('cases closed')
        // Item 3: the "N currently active" line was cut — it was not scoped to
        // the period and answered a different question from the rate.
        ->and($html)->not->toContain('currently active')
        ->and($html)->toContain('analytics-case-completion-trend-chip')
        ->and($html)->toContain('vs last')
        ->and($html)->not->toContain('analytics-case-completion-divider');
});

it('includes an upright peak label overlay markup when peak hours are unlocked', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $this->actingAs($user);

    $html = Livewire::test(Analysis::class)
        ->assertSuccessful()
        ->html();

    // Without seeded peak data the canvas wrap may be empty-state, but the CSS contract
    // and script still guarantee upright HTML positioning (no canvas fillText).
    expect($html)->toContain('Peak appointment hours')
        ->and($html)->toContain('positionPeakLabel')
        ->and($html)->not->toContain("ctx.fillText('Peak'");
});
