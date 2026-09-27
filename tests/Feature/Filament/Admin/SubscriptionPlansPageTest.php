<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SubscriptionPlans;
use Livewire\Livewire;

function validPlanEditPayload(int $planId, array $overrides = []): array
{
    return array_merge([
        'plan_id' => $planId,
        'name' => 'Starter Plus',
        'price' => 14,
        'max_patients' => 50,
        'max_storage_gb' => 1,
        'desc' => 'Was Starter',
        'is_active' => false,
        'has_1_month' => true,
        'has_12_month' => true,
    ], $overrides);
}

function validPlanCreatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Pro',
        'price' => 49,
        'max_patients' => 100,
        'max_storage_gb' => 1,
        'desc' => 'Pro tier',
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ], $overrides);
}

function actingAsAdmin(): User
{
    $admin = User::factory()->admin()->create();
    test()->actingAs($admin);

    return $admin;
}

function actingAsTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();
    test()->actingAs($user);

    return $user;
}

it('lets an admin create a subscription plan', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload())
        ->call('createPlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-add-subscription-plan-modal');

    $plan = SubscriptionPlan::query()->where('name', 'Pro')->first();

    expect($plan)->not->toBeNull()
        ->and($plan->price)->toBe(49.0)
        ->and($plan->is_active)->toBeTrue()
        ->and($plan->has_1_month)->toBeTrue()
        ->and($plan->has_12_month)->toBeTrue();
});

it('persists feature access when creating a subscription plan', function (): void {
    actingAsAdmin();

    $features = [
        'automation_enabled' => true,
        'analytics_exports_enabled' => true,
        'analytics_metrics' => [
            'stat_cards',
            'no_show_by_slot',
            'case_body_areas',
        ],
    ];

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload([
            'name' => 'Pro With Features',
            'features' => $features,
        ]))
        ->call('createPlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-add-subscription-plan-modal');

    $plan = SubscriptionPlan::query()->where('name', 'Pro With Features')->firstOrFail();

    // Asserting against normalizeForForm() alone passes even when every key is
    // filtered out, so the selected keys are named explicitly here.
    expect($plan->features)->toEqual(SubscriptionPlanFeatureCatalog::normalizeForForm($features))
        ->and($plan->features['analytics_metrics'])
        ->toEqualCanonicalizing(['stat_cards', 'no_show_by_slot', 'case_body_areas'])
        ->and($plan->hasAnalyticsMetric('no_show_by_slot'))->toBeTrue()
        ->and($plan->hasAnalyticsMetric('session_peak_hours'))->toBeFalse();
});

it('rejects a duplicate plan name on create', function () {
    actingAsAdmin();
    SubscriptionPlan::factory()->create(['name' => 'Pro']);

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['name' => 'Pro']))
        ->call('createPlan')
        ->assertHasErrors(['createData.name']);

    expect(SubscriptionPlan::query()->where('name', 'Pro')->count())->toBe(1);
});

it('forbids non-admin users from creating a plan', function () {
    actingAsTherapist();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload())
        ->call('createPlan')
        ->assertForbidden();

    expect(SubscriptionPlan::query()->count())->toBe(0);
});

it('lets an admin update an existing plan', function () {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 9.0,
        'is_active' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', validPlanEditPayload($plan->id))
        ->call('updatePlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-subscription-plan-modal')
        ->assertSet('editingPlanId', null);

    $fresh = $plan->fresh();

    expect($fresh->name)->toBe('Starter Plus')
        ->and($fresh->price)->toBe(14.0)
        ->and($fresh->is_active)->toBeFalse()
        ->and($fresh->has_1_month)->toBeTrue()
        ->and($fresh->has_12_month)->toBeTrue();
});

it('shows the admin-assigned free trial in the subscription plans list', function (): void {
    actingAsAdmin();

    SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->assertSuccessful()
        ->assertSee('Free Trial')
        ->assertSee('$0');
});

it('does not allow admin CRUD update payloads to set or reset the free trial flag', function (): void {
    actingAsAdmin();

    $trial = SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $trial->id)
        ->set('editData', validPlanEditPayload($trial->id, [
            'name' => 'Free Trial',
            'price' => 0,
            'max_patients' => 50,
            'max_storage_gb' => 1,
            'desc' => 'Still a trial',
            'is_active' => true,
            'has_1_month' => false,
            'has_12_month' => false,
            'duration_days' => 3,
            'is_free_trial' => false,
        ]))
        ->call('updatePlan')
        ->assertHasNoErrors();

    expect($trial->fresh()->is_free_trial)->toBeTrue();

    $regular = SubscriptionPlan::factory()->create([
        'name' => 'Regular Guard Plan',
        'is_free_trial' => false,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $regular->id)
        ->set('editData', validPlanEditPayload($regular->id, [
            'name' => 'Regular Guard Plan',
            'is_free_trial' => true,
        ]))
        ->call('updatePlan')
        ->assertHasNoErrors();

    expect($regular->fresh()->is_free_trial)->toBeFalse();
});

it('rejects an update that conflicts with another plan name', function () {
    actingAsAdmin();

    SubscriptionPlan::factory()->create(['name' => 'Taken']);
    $plan = SubscriptionPlan::factory()->create(['name' => 'Original']);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', validPlanEditPayload($plan->id, [
            'name' => 'Taken',
            'price' => 30,
            'max_patients' => 60,
            'max_storage_gb' => 2,
            'desc' => null,
            'is_active' => true,
        ]))
        ->call('updatePlan')
        ->assertHasErrors(['editData.name']);

    expect($plan->fresh()->name)->toBe('Original');
});

it('forbids non-admin users from updating a plan', function () {
    actingAsTherapist();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Untouchable',
        'price' => 25.0,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', validPlanEditPayload($plan->id, [
            'name' => 'Hacked',
            'price' => 0,
            'max_patients' => 0,
            'max_storage_gb' => 0,
            'desc' => null,
            'is_active' => true,
        ]))
        ->call('updatePlan')
        ->assertForbidden();

    expect($plan->fresh()->name)->toBe('Untouchable');
});

it('rejects a price equal to or above the upper bound', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['price' => 5000]))
        ->call('createPlan')
        ->assertHasErrors(['createData.price']);
});

it('rejects a plan name shorter than the minimum', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['name' => 'Pr']))
        ->call('createPlan')
        ->assertHasErrors(['createData.name']);
});

it('filters subscription plans by active status through the repository', function () {
    actingAsAdmin();

    SubscriptionPlan::factory()->create(['name' => 'Active Plan', 'is_active' => true]);
    SubscriptionPlan::factory()->create(['name' => 'Inactive Plan', 'is_active' => false]);

    Livewire::test(SubscriptionPlans::class)
        ->set('statusFilter', 'active')
        ->assertSet('plans', fn ($plans): bool => $plans->count() === 1
            && $plans->first()?->name === 'Active Plan')
        ->set('statusFilter', 'inactive')
        ->assertSet('plans', fn ($plans): bool => $plans->count() === 1
            && $plans->first()?->name === 'Inactive Plan');
});

it('filters subscription plans by billing period through the repository', function () {
    actingAsAdmin();

    SubscriptionPlan::factory()->create([
        'name' => 'Monthly Only',
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Annual Only',
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('billingPeriodFilter', '1')
        ->assertSet('plans', fn ($plans): bool => $plans->count() === 1
            && $plans->first()?->name === 'Monthly Only')
        ->set('billingPeriodFilter', '12')
        ->assertSet('plans', fn ($plans): bool => $plans->count() === 1
            && $plans->first()?->name === 'Annual Only');
});

it('shows an empty filter state while keeping filters visible when no plans match', function () {
    actingAsAdmin();

    SubscriptionPlan::factory()->create(['name' => 'Active Only', 'is_active' => true]);

    Livewire::test(SubscriptionPlans::class)
        ->set('statusFilter', 'inactive')
        ->assertSet('hasAnyPlans', true)
        ->assertSet('plans', fn ($plans): bool => $plans->isEmpty());
});

it('creates a plan with only duration in days and no billing months', function (): void {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload([
            'name' => 'Days Only Plan',
            'has_1_month' => false,
            'has_12_month' => false,
            'duration_days' => 3,
        ]))
        ->call('createPlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-add-subscription-plan-modal');

    $plan = SubscriptionPlan::query()->where('name', 'Days Only Plan')->first();

    expect($plan)->not->toBeNull()
        ->and($plan->duration_days)->toBe(3)
        ->and($plan->has_1_month)->toBeFalse()
        ->and($plan->has_12_month)->toBeFalse();
});

function starterPlanForFeatureEditTests(): SubscriptionPlan
{
    return SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 15.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'desc' => 'Starter plan',
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);
}

function therapistSubscribedToPlan(SubscriptionPlan $plan): User
{
    $therapist = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($therapist)->create();

    Subscription::factory()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    return $therapist;
}

it('persists feature changes submitted from the edit plan client payload', function (): void {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 15.0,
        'max_patients' => 50,
        'max_storage_mb' => 1024,
        'desc' => 'Starter plan',
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
        'features' => array_merge(
            SubscriptionPlanFeatureCatalog::starterFeatures(),
            ['automation_enabled' => true],
        ),
    ]);
    $basePayload = SubscriptionPlanFormMapper::planToEditFormData($plan);
    $updatedFeatures = [
        'automation_enabled' => false,
        'analytics_exports_enabled' => false,
        'analytics_metrics' => [
            'stat_cards',
            'case_body_areas',
            'booking_lead_time',
            'session_peak_hours',
        ],
    ];

    Livewire::test(SubscriptionPlans::class)
        ->call(
            'submitEditPlanFromClient',
            (int) $plan->id,
            array_merge($basePayload, ['features' => $updatedFeatures]),
        )
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-subscription-plan-modal');

    expect($plan->fresh()->features)->toEqual(SubscriptionPlanFeatureCatalog::normalizeForForm($updatedFeatures))
        ->and($plan->fresh()->features['analytics_metrics'])->toEqualCanonicalizing([
            'stat_cards',
            'case_body_areas',
            'booking_lead_time',
            'session_peak_hours',
        ]);
});

it('drops analytics metric keys that are not in the catalogue', function (): void {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
    ]);
    $basePayload = SubscriptionPlanFormMapper::planToEditFormData($plan);

    Livewire::test(SubscriptionPlans::class)
        ->call(
            'submitEditPlanFromClient',
            (int) $plan->id,
            array_merge($basePayload, ['features' => [
                'automation_enabled' => false,
                'analytics_exports_enabled' => false,
                'analytics_metrics' => ['stat_cards', 'not_a_real_metric'],
            ]]),
        )
        ->assertHasNoErrors();

    expect($plan->fresh()->features['analytics_metrics'])->toBe(['stat_cards']);
});

it('lets an admin update add-on catalog pricing from the subscription plans page', function (): void {
    actingAsAdmin();

    $addon = AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'sample'],
        ['name' => 'Sample Add-on', 'price' => 15.00, 'is_active' => true],
    );

    Livewire::test(SubscriptionPlans::class)
        ->assertSee('Add-ons')
        ->assertSee('Sample Add-on')
        ->call('submitEditAddonFromClient', (int) $addon->id, [
            'price' => '19.50',
            'is_active' => false,
        ])
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-addon-catalog-modal');

    $addon->refresh();

    expect((float) $addon->price)->toBe(19.5)
        ->and($addon->is_active)->toBeFalse();
});
