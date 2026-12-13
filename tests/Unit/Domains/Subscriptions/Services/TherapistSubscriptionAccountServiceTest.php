<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAccountService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('reports active subscription when subscription_ends_at is in the future', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(20),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'max_patients' => 100,
        'max_storage_mb' => 5120,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 12,
        'total_price' => 300.00,
        'plan_json' => [
            'id' => $plan->id,
            'name' => $plan->name,
            'max_patients' => 100,
            'max_storage_mb' => 5120,
        ],
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['has_active_subscription'])->toBeTrue()
        ->and($context['current_plan']['plan_name'])->toBe('Professional')
        ->and($context['current_plan']['duration_months'])->toBe(12)
        ->and($context['current_plan']['duration_label'])->toBe('12 months')
        ->and($context['current_plan']['total_price_label'])->toBe('$300')
        ->and($context['current_plan']['display_price_label'])->toBe('$25')
        ->and($context['current_plan']['supporting_price_label'])->toBe('billed annually · $300')
        ->and($context['current_plan']['max_patients'])->toBe(100)
        ->and($context['days_remaining'])->toBe(20)
        ->and($context['can_cancel_subscription'])->toBeTrue()
        ->and($context['cancellation_grace_ends_at_label'])->toBe(now()->addDays(20)->format('M j, Y'))
        ->and($context['renewal_opens_at_label'])->toBe(now()->addDays(13)->format('M j, Y'))
        ->and($context['is_cancelled_grace_period'])->toBeFalse();
});

it('reports inactive subscription when subscription_ends_at is in the past', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Starter']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['has_active_subscription'])->toBeFalse()
        ->and($context['current_plan']['plan_name'])->toBe('Starter')
        ->and($context['current_plan']['status_label'])->toBe('Expired');
});

it('returns no registered plan when therapist has no subscription records', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['has_active_subscription'])->toBeFalse()
        ->and($context['current_plan'])->toBeNull();
});

it('uses the latest subscription record for the therapist user id', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addMonth(),
    ]);

    $starter = SubscriptionPlan::factory()->create(['name' => 'Starter']);
    $growth = SubscriptionPlan::factory()->create(['name' => 'Growth']);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $starter->id,
        'duration' => 1,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $growth->id,
        'duration' => 12,
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['current_plan']['plan_name'])->toBe('Growth')
        ->and($context['current_plan']['duration_label'])->toBe('12 months');
});

it('prefers latest plan subscription over a newer manual extension row', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(80),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'max_patients' => 50,
        'max_storage_mb' => 2048,
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 12,
        'total_price' => 99.00,
        'plan_json' => [
            'id' => $plan->id,
            'name' => $plan->name,
            'max_patients' => 50,
            'max_storage_mb' => 2048,
        ],
    ]);

    Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => null,
        'duration' => 0,
        'total_price' => 0,
        'plan_json' => [
            'type' => 'manual_extension',
            'days_added' => 1,
        ],
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['current_plan']['plan_name'])->toBe('Professional')
        ->and($context['current_plan']['duration_label'])->toBe('12 months')
        ->and($context['current_plan']['total_price_label'])->toBe('$99');
});

it('reports cancelled grace period when latest plan subscription is cancelled but access remains', function (): void {
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create([
        'subscription_ends_at' => now()->addDays(5),
    ]);

    $plan = SubscriptionPlan::factory()->create(['name' => 'Grace Plan']);

    Subscription::factory()->cancelled()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);

    $context = app(TherapistSubscriptionAccountService::class)->buildAccountContext($user);

    expect($context['has_active_subscription'])->toBeTrue()
        ->and($context['can_cancel_subscription'])->toBeFalse()
        ->and($context['is_cancelled_grace_period'])->toBeTrue()
        ->and($context['cancellation_grace_ends_at_label'])->toBe(now()->addDays(5)->format('M j, Y'))
        ->and($context['current_plan']['status_label'])->toBe('Cancelled');
});
