<?php

declare(strict_types=1);

use App\Domains\Subscriptions\DTO\AssignPlanSubscriptionData;
use App\Domains\Subscriptions\Exceptions\FreeTrialAlreadyUsedException;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\TherapistSubscriptionAssignmentService;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Therapists\Actions\ApplyTherapistSubscriptionChangesAction;
use App\Domains\Therapists\DTO\UpdateTherapistDTO;
use App\Domains\Therapists\Models\TherapistProfile;
use Database\Seeders\FreeTrialPlanSeeder;
use Database\Seeders\SubscriptionPlanSeeder;

function pilotPlan(array $overrides = []): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create(array_merge([
        'name' => 'Pilot '.uniqid(),
        'price' => 0,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 14,
        'is_free_trial' => true,
    ], $overrides));
}

function assignPilot(TherapistProfile $profile, SubscriptionPlan $plan): Subscription
{
    return app(TherapistSubscriptionAssignmentService::class)->assignPlan(new AssignPlanSubscriptionData(
        therapistProfileId: (int) $profile->id,
        therapistUserId: (int) $profile->user_id,
        planId: (int) $plan->id,
        durationMonths: null,
        discountId: null,
        durationDays: 14,
    ));
}

it('assigns a first free trial and refuses a second one', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = pilotPlan();

    assignPilot($profile, $plan);

    expect(fn () => assignPilot($profile, $plan))->toThrow(FreeTrialAlreadyUsedException::class)
        ->and(Subscription::query()->where('therapist_id', $profile->user_id)->count())->toBe(1);
});

it('refuses a different trial plan once any trial was used', function (): void {
    $profile = TherapistProfile::factory()->create();
    assignPilot($profile, pilotPlan());

    expect(fn () => assignPilot($profile, pilotPlan()))->toThrow(FreeTrialAlreadyUsedException::class);
});

it('remembers a trial through the snapshot after the plan is unflagged', function (): void {
    $profile = TherapistProfile::factory()->create();
    $plan = pilotPlan();
    assignPilot($profile, $plan);
    $plan->update(['is_free_trial' => false]);

    expect(app(SubscriptionRepository::class)->hasUsedFreeTrial((int) $profile->user_id))->toBeTrue();
});

it('does not count paid subscriptions as a used trial', function (): void {
    $profile = TherapistProfile::factory()->create();
    Subscription::factory()->create([
        'therapist_id' => $profile->user_id,
        'plan_id' => SubscriptionPlan::factory()->create(['is_free_trial' => false])->id,
    ]);

    expect(app(SubscriptionRepository::class)->hasUsedFreeTrial((int) $profile->user_id))->toBeFalse();
});

it('refuses an admin edit that moves a past pilot back onto a trial plan', function (): void {
    $profile = TherapistProfile::factory()->create();
    $trial = pilotPlan();
    assignPilot($profile, $trial);
    $paid = SubscriptionPlan::factory()->create(['is_free_trial' => false]);
    Subscription::factory()->create(['therapist_id' => $profile->user_id, 'plan_id' => $paid->id]);

    $action = app(ApplyTherapistSubscriptionChangesAction::class);

    expect(fn () => $action->assertAllowed($profile, new UpdateTherapistDTO(planId: (int) $trial->id)))
        ->toThrow(FreeTrialAlreadyUsedException::class);
});

it('lets an admin edit keep a therapist on the trial they are on', function (): void {
    $profile = TherapistProfile::factory()->create();
    $trial = pilotPlan();
    assignPilot($profile, $trial);

    app(ApplyTherapistSubscriptionChangesAction::class)->assertAllowed($profile, new UpdateTherapistDTO(planId: (int) $trial->id));

    expect(true)->toBeTrue();
});

it('defines the pilot with 100 patients, 1 GB, no WhatsApp automation, no online booking and both exports locked', function (): void {
    $definition = SubscriptionPlanSeeder::freeTrialPlanDefinition();

    expect($definition['price'])->toBe(0.00)
        ->and($definition['max_patients'])->toBe(100)
        ->and($definition['max_storage_mb'])->toBe(1024)
        ->and($definition['duration_days'])->toBe(14)
        ->and($definition['is_free_trial'])->toBeTrue()
        ->and($definition['features']['analytics_exports_enabled'])->toBeFalse()
        ->and($definition['features']['document_exports_enabled'])->toBeFalse()
        ->and($definition['features']['automation_enabled'])->toBeFalse()
        ->and($definition['features']['online_booking_enabled'])->toBeFalse()
        ->and($definition['features']['analytics_metrics'])->not->toContain('reminders_sent')
        ->and($definition['features']['analytics_metrics'])->toEqualCanonicalizing(array_values(array_diff(SubscriptionPlanFeatureCatalog::analyticsMetricKeys(), ['reminders_sent'])));
});

it('creates the free trial plan when it is missing', function (): void {
    $this->seed(FreeTrialPlanSeeder::class);

    $plan = SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->sole();

    expect($plan->is_free_trial)->toBeTrue()
        ->and($plan->max_patients)->toBe(100);
});

it('never overwrites an existing free trial plan from either seeder', function (string $seeder): void {
    $existing = pilotPlan(['name' => SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME, 'max_patients' => 40, 'desc' => 'Edited by admin']);

    $this->seed($seeder);

    $existing->refresh();

    expect(SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->count())->toBe(1)
        ->and($existing->max_patients)->toBe(40)
        ->and($existing->desc)->toBe('Edited by admin');
})->with([FreeTrialPlanSeeder::class, SubscriptionPlanSeeder::class]);
