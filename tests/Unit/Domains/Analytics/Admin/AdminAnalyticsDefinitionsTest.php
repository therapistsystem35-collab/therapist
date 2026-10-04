<?php

declare(strict_types=1);

use App\Domains\Analytics\Admin\Services\AdminAnalyticsDefinitionsService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

function analyticsTherapist(SubscriptionPlan $plan, array $user = [], array $profile = [], array $subscription = []): array
{
    $therapist = User::factory()->therapist()->create($user);
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create(array_merge([
        'subscription_ends_at' => now()->addMonth(),
    ], $profile));
    $row = Subscription::factory()->create(array_merge([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
        'status' => 'active',
    ], $subscription));

    return [$therapist, $row];
}

it('uses only the effective latest subscription and excludes expired disabled deleted and demo paying accounts', function (): void {
    $paid = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    $trial = SubscriptionPlan::factory()->create(['is_free_trial' => true]);
    [$paying] = analyticsTherapist($paid);
    [$trialUser] = analyticsTherapist($trial);
    [$expired] = analyticsTherapist($paid, profile: ['subscription_ends_at' => now()->subMinute()]);
    [$disabled] = analyticsTherapist($paid, user: ['is_active' => false]);
    [$deleted] = analyticsTherapist($paid);
    $deleted->delete();
    [$demo, $demoSubscription] = analyticsTherapist($paid);
    Payment::factory()->paid()->create(['subscription_id' => $demoSubscription->id, 'payment_provider' => 'demo']);

    [$latestTrial, $oldPaid] = analyticsTherapist($paid);
    $oldPaid->update(['created_at' => now()->subMonth()]);
    Subscription::factory()->create([
        'therapist_id' => $latestTrial->id,
        'plan_id' => $trial->id,
        'status' => 'active',
        'created_at' => now(),
    ]);

    $definitions = app(AdminAnalyticsDefinitionsService::class);

    expect($definitions->activeTherapists()->get()->pluck('therapist_id')->all())
        ->toEqualCanonicalizing([$paying->id, $trialUser->id, $demo->id, $latestTrial->id])
        ->and($definitions->payingTherapists()->get()->pluck('therapist_id')->all())->toBe([$paying->id])
        ->and($definitions->trialTherapists()->get()->pluck('therapist_id')->all())->toEqualCanonicalizing([$trialUser->id, $latestTrial->id]);
});

it('defines inactive trials as open trials with no login in seven days including null', function (): void {
    $trial = SubscriptionPlan::factory()->create(['is_free_trial' => true]);
    [$never] = analyticsTherapist($trial, user: ['last_login_at' => null]);
    [$old] = analyticsTherapist($trial, user: ['last_login_at' => now()->subDays(8)]);
    analyticsTherapist($trial, user: ['last_login_at' => now()->subDays(6)]);

    expect(app(AdminAnalyticsDefinitionsService::class)->inactiveTrials()->get()->pluck('therapist_id')->all())
        ->toEqualCanonicalizing([$never->id, $old->id]);
});

it('counts distinct patients platform-wide and non-deleted relationship rows for one therapist', function (): void {
    $paid = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    [$first] = analyticsTherapist($paid);
    [$second] = analyticsTherapist($paid);
    $patientUser = User::factory()->patient()->create();
    Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $first->id]);
    Patient::factory()->create(['user_id' => $patientUser->id, 'therapist_id' => $second->id]);

    $service = app(\App\Domains\Analytics\Admin\Services\AdminAnalyticsService::class);
    $all = app(\App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository::class)->overview($service->buildFilter('30_days'));
    $one = app(\App\Domains\Analytics\Admin\Interface\Repositories\IAdminAnalyticsRepository::class)->overview($service->buildFilter('30_days', therapistId: $first->id));

    expect($all['current']['patients'])->toBe(1)
        ->and($one['current']['patients'])->toBe(1);
});
