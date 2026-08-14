<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Actions\CreateSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\DeleteSubscriptionPlanAction;
use App\Domains\Subscriptions\Actions\UpdateSubscriptionPlanAction;
use App\Domains\Subscriptions\DTO\CreateSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\DeleteSubscriptionPlanDTO;
use App\Domains\Subscriptions\DTO\UpdateSubscriptionPlanDTO;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Exceptions\SubscriptionPlanCannotBeDeleted;
use App\Domains\Subscriptions\Interface\Repositories\ISubscriptionPlanRepository;
use App\Domains\Subscriptions\Interface\Services\ISubscriptionPlanService;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Repositories\SubscriptionPlanRepository;
use App\Domains\Subscriptions\Services\SubscriptionPlanService;
use App\Domains\System_Loggings\Models\AuditLog;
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
        maxPatients: 250,
        maxStorageMb: 4096,
        desc: 'Pro tier',
        isActive: true,
        has1Month: true,
        has12Month: true,
    );

    $plan = app(CreateSubscriptionPlanAction::class)->execute($dto);

    expect($plan)
        ->toBeInstanceOf(SubscriptionPlan::class)
        ->name->toBe('Pro')
        ->price->toBe(49.0)
        ->max_storage_mb->toBe(4096)
        ->is_active->toBeTrue();

    $this->assertDatabaseHas('subscription_plans', [
        'name' => 'Pro',
        'max_patients' => 250,
        'is_active' => 1,
    ]);
});

it('writes an audit log row when a subscription plan is created', function () {
    $dto = new CreateSubscriptionPlanDTO(
        name: 'Audit Create',
        price: 19.0,
        maxPatients: 10,
        maxStorageMb: 512,
        desc: 'audit create',
        isActive: true,
        has1Month: false,
        has12Month: false,
        durationDays: 3,
    );

    $plan = app(CreateSubscriptionPlanAction::class)->execute($dto);

    $log = AuditLog::query()
        ->where('entity_type', SubscriptionPlan::class)
        ->where('entity_id', $plan->id)
        ->where('action', 'subscription_plan.created')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->old_values)->toBeNull()
        ->and($log->new_values)->toBeArray()
        ->and($log->new_values['name'] ?? null)->toBe('Audit Create')
        ->and($log->new_values['max_storage_mb'] ?? null)->toBe(512)
        ->and($log->new_values['duration_days'] ?? null)->toBe(3)
        ->and($log->new_values['is_free_trial'] ?? null)->toBeFalse();
});

it('updates an existing plan in place', function () {
    $existing = SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 9.0,
    ]);

    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Starter Plus',
        price: 14.0,
        maxPatients: 50,
        maxStorageMb: 1024,
        desc: 'Was Starter',
        isActive: true,
        has1Month: true,
        has12Month: true,
    );

    $updated = app(UpdateSubscriptionPlanAction::class)->execute($existing->id, $dto);

    expect($updated->id)->toBe($existing->id)
        ->and($updated->name)->toBe('Starter Plus')
        ->and($updated->price)->toBe(14.0);

    $this->assertDatabaseHas('subscription_plans', [
        'id' => $existing->id,
        'name' => 'Starter Plus',
    ]);

    $this->assertDatabaseMissing('subscription_plans', [
        'id' => $existing->id,
        'name' => 'Starter',
    ]);
});

it('writes an audit log row when a subscription plan is updated', function () {
    $existing = SubscriptionPlan::factory()->create([
        'name' => 'Audit Before',
        'price' => 10.0,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    app(UpdateSubscriptionPlanAction::class)->execute($existing->id, new UpdateSubscriptionPlanDTO(
        name: 'Audit After',
        price: 11.0,
        maxPatients: 15,
        maxStorageMb: 640,
        desc: 'audit update',
        isActive: false,
        has1Month: false,
        has12Month: false,
        durationDays: 3,
    ));

    $log = AuditLog::query()
        ->where('entity_type', SubscriptionPlan::class)
        ->where('entity_id', $existing->id)
        ->where('action', 'subscription_plan.updated')
        ->orderByDesc('id')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->old_values)->toBeArray()
        ->and($log->new_values)->toBeArray()
        ->and($log->old_values['name'] ?? null)->toBe('Audit Before')
        ->and($log->new_values['name'] ?? null)->toBe('Audit After')
        ->and($log->new_values['is_active'] ?? null)->toBeFalse()
        ->and($log->old_values['duration_days'] ?? null)->toBe(3)
        ->and($log->new_values['duration_days'] ?? null)->toBe(3)
        ->and($log->old_values['is_free_trial'] ?? null)->toBeTrue()
        ->and($log->new_values['is_free_trial'] ?? null)->toBeTrue();
});

it('throws when updating a non-existent plan', function () {
    $dto = new UpdateSubscriptionPlanDTO(
        name: 'Nope',
        price: 0.0,
        maxPatients: 0,
        maxStorageMb: 0,
        desc: null,
        isActive: false,
        has1Month: false,
        has12Month: false,
    );

    app(UpdateSubscriptionPlanAction::class)->execute(99_999, $dto);
})->throws(ModelNotFoundException::class);

it('lists all plans ordered by name then id', function () {
    $beta = SubscriptionPlan::factory()->create(['name' => 'Beta']);
    $alpha = SubscriptionPlan::factory()->create(['name' => 'Alpha']);
    $gamma = SubscriptionPlan::factory()->create(['name' => 'Gamma']);

    $listed = app(ISubscriptionPlanRepository::class)->listAll(null);

    expect($listed)->toHaveCount(3)
        ->and($listed->pluck('id')->all())->toBe([
            $alpha->id,
            $beta->id,
            $gamma->id,
        ]);
});

it('filters listAll by is_active when given a boolean', function () {
    SubscriptionPlan::factory()->create(['is_active' => true]);
    SubscriptionPlan::factory()->inactive()->create();

    expect(app(ISubscriptionPlanRepository::class)->listAll(true))->toHaveCount(1)
        ->and(app(ISubscriptionPlanRepository::class)->listAll(false))->toHaveCount(1)
        ->and(app(ISubscriptionPlanRepository::class)->listAll(null))->toHaveCount(2);
});

it('filters listFiltered by billing period at the query level', function () {
    SubscriptionPlan::factory()->create([
        'name' => 'Monthly',
        'has_1_month' => true,
        'has_12_month' => false,
    ]);
    SubscriptionPlan::factory()->create([
        'name' => 'Annual',
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    $repository = app(ISubscriptionPlanRepository::class);

    expect($repository->listFiltered(new \App\Domains\Subscriptions\DTO\ListSubscriptionPlansData(billingMonths: 1)))
        ->toHaveCount(1)
        ->and($repository->listFiltered(new \App\Domains\Subscriptions\DTO\ListSubscriptionPlansData(billingMonths: 1))->first()?->name)
        ->toBe('Monthly');
});

it('reports existsByName accurately', function () {
    SubscriptionPlan::factory()->create(['name' => 'Pro']);

    $repo = app(ISubscriptionPlanRepository::class);

    expect($repo->existsByName('Pro'))->toBeTrue()
        ->and($repo->existsByName('does-not-exist'))->toBeFalse();
});

it('deletes a plan when no subscriptions reference it', function () {
    $plan = SubscriptionPlan::factory()->create(['name' => 'Audit Delete Target']);

    app(DeleteSubscriptionPlanAction::class)->execute(new DeleteSubscriptionPlanDTO(planId: (int) $plan->id));

    $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);

    $log = AuditLog::query()
        ->where('entity_type', SubscriptionPlan::class)
        ->where('entity_id', $plan->id)
        ->where('action', 'subscription_plan.deleted')
        ->first();

    expect($log)->not->toBeNull()
        ->and($log->new_values)->toBeNull()
        ->and($log->old_values)->toBeArray()
        ->and($log->old_values['name'] ?? null)->toBe('Audit Delete Target');
});

it('deletes all related discounts before removing the plan', function () {
    $plan = SubscriptionPlan::factory()->create(['name' => 'Discount Cleanup Target']);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Fixed,
        'discount_value' => 5,
        'is_active' => false,
    ]);

    app(DeleteSubscriptionPlanAction::class)->execute(new DeleteSubscriptionPlanDTO(planId: (int) $plan->id));

    $this->assertDatabaseMissing('subscription_plans', ['id' => $plan->id]);
    expect(DiscountSubscriptionPlan::query()->where('subscription_plan_id', $plan->id)->count())->toBe(0);
});

it('refuses to delete a plan that still has subscriptions and writes no delete audit log', function () {
    $plan = SubscriptionPlan::factory()->create();
    $therapist = User::factory()->create();

    Subscription::query()->create([
        'therapist_id' => $therapist->id,
        'plan_id' => $plan->id,
    ]);

    $before = AuditLog::query()->count();

    expect(fn () => app(DeleteSubscriptionPlanAction::class)->execute(new DeleteSubscriptionPlanDTO(planId: (int) $plan->id)))
        ->toThrow(SubscriptionPlanCannotBeDeleted::class);

    expect(AuditLog::query()->count())->toBe($before);
});
