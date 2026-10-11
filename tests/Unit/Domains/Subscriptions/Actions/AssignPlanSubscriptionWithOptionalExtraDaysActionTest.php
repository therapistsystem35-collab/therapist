<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\AssignPlanSubscriptionWithOptionalExtraDaysAction;
use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionWithOptionalExtraDaysData;
use App\Domains\Subscriptions\Enums\AddValidityDaySource;
use App\Domains\Subscriptions\Models\AddValidityDay;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

it('assigns a plan and optional extra days via the chain result', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Chain Plan',
        'has_1_month' => true,
        'is_active' => true,
    ]);

    $result = app(AssignPlanSubscriptionWithOptionalExtraDaysAction::class)->execute(
        new AssignPlanSubscriptionWithOptionalExtraDaysData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $profile->user_id,
            formData: [
                'plan_id' => (string) $plan->id,
                'duration_months' => '1',
                'include_discount' => '0',
                'discount_id' => '',
                'extra_days' => '5',
                'extra_days_notes' => 'bonus',
            ],
        ),
    );

    expect($result->succeeded)->toBeTrue()
        ->and($result->extraDaysFailed)->toBeFalse()
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->whereNotNull('plan_id')->exists())->toBeTrue()
        ->and(AddValidityDay::query()->where('therapist_id', $profile->user_id)->count())->toBe(1)
        ->and(AddValidityDay::query()->where('therapist_id', $profile->user_id)->value('source'))->toBe(AddValidityDaySource::PlanExtraDays);
});

it('returns a failure result for an invalid duration on the plan', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'has_1_month' => true,
        'has_12_month' => false,
        'is_active' => true,
    ]);

    $result = app(AssignPlanSubscriptionWithOptionalExtraDaysAction::class)->execute(
        new AssignPlanSubscriptionWithOptionalExtraDaysData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $profile->user_id,
            formData: [
                'plan_id' => (string) $plan->id,
                'duration_months' => '12',
                'include_discount' => '0',
            ],
        ),
    );

    expect($result->succeeded)->toBeFalse()
        ->and($result->errorMessage)->toBe('The selected duration is not available for this plan.')
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});

it('skips blank extra days without failing the plan assignment', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $profile = TherapistProfile::factory()->create();
    $plan = SubscriptionPlan::factory()->create([
        'has_1_month' => true,
        'is_active' => true,
    ]);

    $result = app(AssignPlanSubscriptionWithOptionalExtraDaysAction::class)->execute(
        new AssignPlanSubscriptionWithOptionalExtraDaysData(
            therapistProfileId: (int) $profile->id,
            therapistUserId: (int) $profile->user_id,
            formData: [
                'plan_id' => (string) $plan->id,
                'duration_months' => '1',
                'include_discount' => '0',
                'extra_days' => '',
            ],
        ),
    );

    expect($result->succeeded)->toBeTrue()
        ->and($result->extraDaysFailed)->toBeFalse()
        ->and(AddValidityDay::query()->where('therapist_id', $profile->user_id)->count())->toBe(0);
});
