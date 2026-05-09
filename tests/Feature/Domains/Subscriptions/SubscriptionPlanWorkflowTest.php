<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\DeleteSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\DeleteSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\BillingCycle;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

it('binds the repository interface to the eloquent implementation', function () {
    expect(app(ISubscriptionPlanRepository::class))
        ->toBeInstanceOf(SubscriptionPlanRepository::class);
});

it('binds the service interface to the concrete service', function () {
    expect(app(ISubscriptionPlanService::class))
        ->toBeInstanceOf(SubscriptionPlanService::class);
});

it('creates a plan with all attributes through the action pipeline', function () {
    $dto = new CreateSubscriptionPlanDTO(
        name: 'Pro',
        price: 49.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 250,
        maxDocuments: 1500,
        maxTemplates: 30,
        maxStorageMb: 4096,
        maxWorkoutSessionsPerMonth: 1500,
        desc: 'Pro tier',
        isActive: true,
        sortOrder: 2,
    );

    $plan = app(CreateSubscriptionPlanAction::class)->execute($dto);

    expect($plan)
        ->toBeInstanceOf(SubscriptionPlan::class)
        ->name->toBe('Pro')
        ->price->toBe(49.0)
        ->billing_cycle->toBe(BillingCycle::Monthly)
        ->max_storage_mb->toBe(4096)
        ->is_active->toBeTrue();

    $this->assertDatabaseHas('subscription_plans', [
        'name' => 'Pro',
        'currency' => 'USD',
        'billing_cycle' => 'monthly',
        'max_patients' => 250,
        'is_active' => 1,
    ]);
});

it('updates an existing plan in place', function () {
    $existing = SubscriptionPlan::factory()->monthly()->create([
        'name' => 'Starter',
        'price' => 9.0,
        'sort_order' => 0,
    ]);

    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Starter Plus',
        price: 14.0,
        currency: 'USD',
        billingCycle: BillingCycle::Yearly,
        maxPatients: 50,
        maxDocuments: 250,
        maxTemplates: 10,
        maxStorageMb: 1024,
        maxWorkoutSessionsPerMonth: 200,
        desc: 'Was Starter',
        isActive: true,
        sortOrder: 3,
    );

    $updated = app(UpdateSubscriptionPlanAction::class)->execute($existing->id, $dto);

    expect($updated->id)->toBe($existing->id)
        ->and($updated->name)->toBe('Starter Plus')
        ->and($updated->price)->toBe(14.0)
        ->and($updated->billing_cycle)->toBe(BillingCycle::Yearly)
        ->and($updated->sort_order)->toBe(3);

    $this->assertDatabaseHas('subscription_plans', [
        'id' => $existing->id,
        'name' => 'Starter Plus',
        'billing_cycle' => 'yearly',
    ]);

    $this->assertDatabaseMissing('subscription_plans', [
        'id' => $existing->id,
        'name' => 'Starter',
    ]);
});

it('throws when updating a non-existent plan', function () {
    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Nope',
        price: 0.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 0,
        maxDocuments: 0,
        maxTemplates: 0,
        maxStorageMb: 0,
        maxWorkoutSessionsPerMonth: 0,
        desc: null,
        isActive: false,
        sortOrder: 0,
    );

    app(UpdateSubscriptionPlanAction::class)->execute(99_999, $dto);
})->throws(ModelNotFoundException::class);

it('lists all plans ordered by sort_order then id', function () {
    $secondCreatedButLowerOrder = SubscriptionPlan::factory()->create(['sort_order' => 0]);
    $firstCreatedHighOrder = SubscriptionPlan::factory()->create(['sort_order' => 5]);
    $secondLowOrder = SubscriptionPlan::factory()->create(['sort_order' => 0]);

    $listed = app(ISubscriptionPlanRepository::class)->listAll(null);

    expect($listed)->toHaveCount(3);

    $listedIds = $listed->pluck('id')->all();

    expect($listedIds[0])->toBe($secondCreatedButLowerOrder->id)
        ->and($listedIds[1])->toBe($secondLowOrder->id)
        ->and($listedIds[2])->toBe($firstCreatedHighOrder->id);
});

it('filters listAll by is_active when given a boolean', function () {
    SubscriptionPlan::factory()->create(['is_active' => true]);
    SubscriptionPlan::factory()->inactive()->create();

    expect(app(ISubscriptionPlanRepository::class)->listAll(true))->toHaveCount(1)
        ->and(app(ISubscriptionPlanRepository::class)->listAll(false))->toHaveCount(1)
        ->and(app(ISubscriptionPlanRepository::class)->listAll(null))->toHaveCount(2);
});

it('reports existsByName accurately', function () {
    SubscriptionPlan::factory()->create(['name' => 'Pro']);

    $repo = app(ISubscriptionPlanRepository::class);

    expect($repo->existsByName('Pro'))->toBeTrue()
        ->and($repo->existsByName('does-not-exist'))->toBeFalse();
});

it('lists occupied sort orders and can exclude one plan', function () {
    $a = SubscriptionPlan::factory()->create(['sort_order' => 1, 'name' => 'Plan A']);
    SubscriptionPlan::factory()->create(['sort_order' => 5, 'name' => 'Plan B']);

    $repo = app(ISubscriptionPlanRepository::class);

    expect($repo->occupiedSortOrders(null))->toBe([1, 5])
        ->and($repo->occupiedSortOrders($a->id))->toBe([5]);
});

it('assigns the first free sort_order on create when the requested slot is taken', function () {
    SubscriptionPlan::factory()->create(['sort_order' => 0, 'name' => 'Taken']);

    $dto = new CreateSubscriptionPlanDTO(
        name: 'Next',
        price: 19.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 10,
        maxDocuments: 50,
        maxTemplates: 5,
        maxStorageMb: 512,
        maxWorkoutSessionsPerMonth: 100,
        desc: null,
        isActive: true,
        sortOrder: 0,
    );

    $plan = app(CreateSubscriptionPlanAction::class)->execute($dto);

    expect($plan->sort_order)->toBe(1);
});

it('assigns the first free sort_order on update when another plan owns the requested slot', function () {
    SubscriptionPlan::factory()->create(['sort_order' => 0, 'name' => 'Alpha']);
    $beta = SubscriptionPlan::factory()->create(['sort_order' => 2, 'name' => 'Beta']);

    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Beta Plus',
        price: 29.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 20,
        maxDocuments: 80,
        maxTemplates: 8,
        maxStorageMb: 1024,
        maxWorkoutSessionsPerMonth: 200,
        desc: null,
        isActive: true,
        sortOrder: 0,
    );

    $updated = app(UpdateSubscriptionPlanAction::class)->execute($beta->id, $dto);

    expect($updated->sort_order)->toBe(1);
});

it('keeps the requested sort_order when updating if another plan does not occupy it', function () {
    SubscriptionPlan::factory()->create(['sort_order' => 0, 'name' => 'Alpha']);
    $beta = SubscriptionPlan::factory()->create(['sort_order' => 1, 'name' => 'Beta']);

    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Beta Plus',
        price: 29.0,
        currency: 'USD',
        billingCycle: BillingCycle::Monthly,
        maxPatients: 20,
        maxDocuments: 80,
        maxTemplates: 8,
        maxStorageMb: 1024,
        maxWorkoutSessionsPerMonth: 200,
        desc: null,
        isActive: true,
        sortOrder: 9,
    );

    $updated = app(UpdateSubscriptionPlanAction::class)->execute($beta->id, $dto);

    expect($updated->sort_order)->toBe(9);
});

it('deletes a plan when no subscriptions reference it', function () {
    $plan = SubscriptionPlan::factory()->create();

    app(DeleteSubscriptionPlanAction::class)->execute(new DeleteSubscriptionPlanDTO(planId: (int) $plan->id));

    $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);
});

it('refuses to delete a plan that still has subscriptions', function () {
    $plan = SubscriptionPlan::factory()->create();
    $therapist = User::factory()->create();

    Subscription::query()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
        'status' => 'trial',
    ]);

    app(DeleteSubscriptionPlanAction::class)->execute(new DeleteSubscriptionPlanDTO(planId: (int) $plan->id));
})->throws(SubscriptionPlanCannotBeDeleted::class);
