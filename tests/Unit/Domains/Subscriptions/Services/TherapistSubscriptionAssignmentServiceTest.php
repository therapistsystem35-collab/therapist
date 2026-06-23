<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionDurationCalculator;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

it('assigns a plan subscription and resets the window from now with the selected duration', function (): void {
    $this->freezeTime();

    // A still-active future end date must be discarded and reset from now.
    $profile = TherapistProfile::factory()->create([
        'subscription_ends_at' => now()->addDays(3),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
        'price' => 15,
    ]);

    $expectedEndsAt = SubscriptionDurationCalculator::fromNow(
        SubscriptionDurationCalculator::daysFromMonths(3),
    );

    /** @var TherapistSubscriptionAssignmentService $service */
    $service = app(TherapistSubscriptionAssignmentService::class);

    $subscription = $service->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        planId: (int) $plan->id,
        durationMonths: 3,
        discountId: null,
    ));

    $profile->refresh();

    expect($subscription)->toBeInstanceOf(Subscription::class)
        ->and((int) $subscription->therapist_id)->toBe((int) $profile->user_id)
        ->and((int) $subscription->plan_id)->toBe((int) $plan->id)
        ->and($subscription->duration)->toBe(3)
        ->and((float) $subscription->total_price)->toBe(45.0)
        ->and($profile->subscription_ends_at?->toDateTimeString())->toBe($expectedEndsAt->toDateTimeString())
        ->and(DB::table('subscriptions')->where('therapist_id', $profile->user_id)->count())->toBe(1);
});
