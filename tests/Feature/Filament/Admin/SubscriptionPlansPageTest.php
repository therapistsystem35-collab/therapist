<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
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
        'max_storage_mb' => 1024,
        'desc' => 'Was Starter',
        'is_active' => false,
        'has_1_month' => true,
        'has_3_month' => false,
        'has_6_month' => true,
        'has_12_month' => false,
    ], $overrides);
}

function validPlanCreatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Pro',
        'price' => 49,
        'max_patients' => 100,
        'max_storage_mb' => 1024,
        'desc' => 'Pro tier',
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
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
        ->and($plan->has_3_month)->toBeTrue()
        ->and($plan->has_6_month)->toBeFalse();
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

it('rejects negative max_patients on create', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['max_patients' => -1]))
        ->call('createPlan')
        ->assertHasErrors(['createData.max_patients']);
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
        ->and($fresh->has_6_month)->toBeTrue()
        ->and($fresh->has_12_month)->toBeFalse();
});

it('allows an update that keeps the same name (unique-ignore-self)', function () {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Original',
        'price' => 19.0,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', validPlanEditPayload($plan->id, [
            'name' => 'Original',
            'price' => 22,
            'max_patients' => 60,
            'max_storage_mb' => 2048,
            'desc' => 'still original',
            'is_active' => true,
        ]))
        ->call('updatePlan')
        ->assertHasNoErrors();

    expect($plan->fresh()->price)->toBe(22.0);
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
            'max_storage_mb' => 2048,
            'desc' => null,
            'is_active' => true,
        ]))
        ->call('updatePlan')
        ->assertHasErrors(['editData.name']);

    expect($plan->fresh()->name)->toBe('Original');
});

it('updatePlan returns silently when no plan is currently being edited', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->call('updatePlan')
        ->assertHasNoErrors()
        ->assertNotDispatched('close-edit-subscription-plan-modal');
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
            'max_storage_mb' => 0,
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

it('accepts a price just under the upper bound', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['price' => 4999.99]))
        ->call('createPlan')
        ->assertHasNoErrors();
});

it('rejects a negative price', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['price' => -1]))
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

it('rejects a plan name longer than the maximum', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['name' => str_repeat('a', 121)]))
        ->call('createPlan')
        ->assertHasErrors(['createData.name']);
});

it('rejects max_patients at or above 5000', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['max_patients' => 5000]))
        ->call('createPlan')
        ->assertHasErrors(['createData.max_patients']);
});

it('rejects max_storage_mb above 102400', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['max_storage_mb' => 102401]))
        ->call('createPlan')
        ->assertHasErrors(['createData.max_storage_mb']);
});

it('rejects a description longer than 1000 characters', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['desc' => str_repeat('x', 1001)]))
        ->call('createPlan')
        ->assertHasErrors(['createData.desc']);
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
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Annual Only',
        'has_1_month' => false,
        'has_3_month' => false,
        'has_6_month' => false,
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

it('does not load client-side plan filter javascript', function () {
    actingAsAdmin();

    SubscriptionPlan::factory()->create();

    $this->get(SubscriptionPlans::getUrl(panel: 'admin'))
        ->assertOk()
        ->assertDontSee('PlanStatusFilterJS', false);
});

it('creates a plan with only duration in days and no billing months', function (): void {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload([
            'name' => 'Days Only Plan',
            'has_1_month' => false,
            'has_3_month' => false,
            'has_6_month' => false,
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
        ->and($plan->has_3_month)->toBeFalse()
        ->and($plan->has_6_month)->toBeFalse()
        ->and($plan->has_12_month)->toBeFalse();
});

it('rejects a plan with neither billing months nor duration days', function (): void {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload([
            'name' => 'No Duration Plan',
            'has_1_month' => false,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
            'duration_days' => null,
        ]))
        ->call('createPlan')
        ->assertHasErrors(['createData.has_12_month']);

    expect(SubscriptionPlan::query()->where('name', 'No Duration Plan')->exists())->toBeFalse();
});

it('rejects invalid duration days on plan create', function (): void {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload([
            'name' => 'Bad Days Plan',
            'has_1_month' => false,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
            'duration_days' => 1001,
        ]))
        ->call('createPlan')
        ->assertHasErrors(['createData.duration_days']);

    expect(SubscriptionPlan::query()->where('name', 'Bad Days Plan')->exists())->toBeFalse();
});

it('updates a plan with duration in days', function (): void {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Editable Days Plan',
        'price' => 9.0,
        'has_1_month' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', validPlanEditPayload($plan->id, [
            'name' => 'Editable Days Plan Plus',
            'has_1_month' => false,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
            'duration_days' => 14,
        ]))
        ->call('updatePlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-subscription-plan-modal');

    expect($plan->fresh()->name)->toBe('Editable Days Plan Plus')
        ->and($plan->fresh()->duration_days)->toBe(14);
});
