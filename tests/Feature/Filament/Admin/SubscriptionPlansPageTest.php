<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\BillingCycle;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\SubscriptionPlans;
use Livewire\Livewire;

function validPlanCreatePayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Pro',
        'price' => 49,
        'currency' => 'USD',
        'billing_cycle' => 'monthly',
        'max_patients' => 100,
        'max_documents' => 500,
        'max_templates' => 20,
        'max_storage_mb' => 1024,
        'max_workout_sessions_per_month' => 1000,
        'desc' => 'Pro tier',
        'is_active' => true,
        'sort_order' => 1,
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
        ->assertDispatched('close-add-plan');

    $plan = SubscriptionPlan::query()->where('name', 'Pro')->first();

    expect($plan)->not->toBeNull()
        ->and($plan->billing_cycle)->toBe(BillingCycle::Monthly)
        ->and($plan->price)->toBe(49.0)
        ->and($plan->is_active)->toBeTrue();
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

it('rejects an invalid billing cycle on create', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->set('createData', validPlanCreatePayload(['billing_cycle' => 'biennial']))
        ->call('createPlan')
        ->assertHasErrors(['createData.billing_cycle']);

    expect(SubscriptionPlan::query()->count())->toBe(0);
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

    $plan = SubscriptionPlan::factory()->monthly()->create([
        'name' => 'Starter',
        'price' => 9.0,
        'is_active' => true,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', [
            'plan_id' => $plan->id,
            'name' => 'Starter Plus',
            'price' => 14,
            'currency' => 'USD',
            'billing_cycle' => 'yearly',
            'max_patients' => 50,
            'max_documents' => 200,
            'max_templates' => 8,
            'max_storage_mb' => 1024,
            'max_workout_sessions_per_month' => 250,
            'desc' => 'Was Starter',
            'is_active' => false,
            'sort_order' => 4,
        ])
        ->call('updatePlan')
        ->assertHasNoErrors()
        ->assertDispatched('close-edit-plan')
        ->assertSet('editingPlanId', null);

    $fresh = $plan->fresh();

    expect($fresh->name)->toBe('Starter Plus')
        ->and($fresh->price)->toBe(14.0)
        ->and($fresh->billing_cycle)->toBe(BillingCycle::Yearly)
        ->and($fresh->is_active)->toBeFalse()
        ->and($fresh->sort_order)->toBe(4);
});

it('allows an update that keeps the same name (unique-ignore-self)', function () {
    actingAsAdmin();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Original',
        'price' => 19.0,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', [
            'plan_id' => $plan->id,
            'name' => 'Original',
            'price' => 22,
            'currency' => 'USD',
            'billing_cycle' => 'monthly',
            'max_patients' => 60,
            'max_documents' => 300,
            'max_templates' => 12,
            'max_storage_mb' => 2048,
            'max_workout_sessions_per_month' => 500,
            'desc' => 'still original',
            'is_active' => true,
            'sort_order' => 1,
        ])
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
        ->set('editData', [
            'plan_id' => $plan->id,
            'name' => 'Taken',
            'price' => 30,
            'currency' => 'USD',
            'billing_cycle' => 'monthly',
            'max_patients' => 60,
            'max_documents' => 300,
            'max_templates' => 12,
            'max_storage_mb' => 2048,
            'max_workout_sessions_per_month' => 500,
            'desc' => null,
            'is_active' => true,
            'sort_order' => 1,
        ])
        ->call('updatePlan')
        ->assertHasErrors(['editData.name']);

    expect($plan->fresh()->name)->toBe('Original');
});

it('updatePlan returns silently when no plan is currently being edited', function () {
    actingAsAdmin();

    Livewire::test(SubscriptionPlans::class)
        ->call('updatePlan')
        ->assertHasNoErrors()
        ->assertNotDispatched('close-edit-plan');
});

it('forbids non-admin users from updating a plan', function () {
    actingAsTherapist();

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Untouchable',
        'price' => 25.0,
    ]);

    Livewire::test(SubscriptionPlans::class)
        ->set('editingPlanId', $plan->id)
        ->set('editData', [
            'plan_id' => $plan->id,
            'name' => 'Hacked',
            'price' => 0,
            'currency' => 'USD',
            'billing_cycle' => 'monthly',
            'max_patients' => 0,
            'max_documents' => 0,
            'max_templates' => 0,
            'max_storage_mb' => 0,
            'max_workout_sessions_per_month' => 0,
            'desc' => null,
            'is_active' => true,
            'sort_order' => 0,
        ])
        ->call('updatePlan')
        ->assertForbidden();

    expect($plan->fresh()->name)->toBe('Untouchable');
});

it('exposes the billing cycle options for the modal selects', function () {
    actingAsAdmin();

    $component = Livewire::test(SubscriptionPlans::class);
    $options = $component->instance()->billingCycleOptions;

    expect($options)->toEqual([
        ['value' => 'monthly', 'label' => 'Monthly'],
        ['value' => 'quarterly', 'label' => 'Quarterly'],
        ['value' => 'yearly', 'label' => 'Yearly'],
    ]);
});
