<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Core\Seeds\Actions\RunCatalogSeederAction;
use App\Core\Seeds\Enums\CatalogSeederKey;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;

it('seeds subscription plans and writes an audit log', function (): void {
    $admin = User::factory()->admin()->create();

    app(RunCatalogSeederAction::class)->execute(CatalogSeederKey::SubscriptionPlans, (int) $admin->id);

    $freeTrial = SubscriptionPlan::query()
        ->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)
        ->first();

    expect($freeTrial)->not->toBeNull()
        ->and($freeTrial?->duration_days)->toBe(SubscriptionPlanSeeder::FREE_TRIAL_DURATION_DAYS)
        ->and(SubscriptionPlan::query()->where('name', 'Starter')->exists())->toBeTrue()
        ->and(SubscriptionPlan::query()->where('name', 'Basic')->exists())->toBeTrue();

    $log = AuditLog::query()->where('action', 'system.catalog_seeder_run')->latest('id')->first();

    expect($log)->not->toBeNull()
        ->and($log->user_id)->toBe($admin->id)
        ->and($log->new_values['key'] ?? null)->toBe(CatalogSeederKey::SubscriptionPlans->value);
});

it('seeds physical exam templates idempotently', function (): void {
    $admin = User::factory()->admin()->create();
    $action = app(RunCatalogSeederAction::class);

    $action->execute(CatalogSeederKey::PhysicalExamTemplates, (int) $admin->id);
    $action->execute(CatalogSeederKey::PhysicalExamTemplates, (int) $admin->id);

    expect(Template::query()->whereIn('name', PhysicalExamSystemTemplates::names())->count())->toBe(3);
});

it('seeds admin accounts including admin@example.com', function (): void {
    $actor = User::factory()->admin()->create([
        'email' => 'actor-seeds@example.com',
    ]);

    app(RunCatalogSeederAction::class)->execute(CatalogSeederKey::AdminAccounts, (int) $actor->id);

    expect(User::query()->where('email', 'admin@example.com')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'admin2@example.com')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'admin3@example.com')->exists())->toBeTrue();
});

it('does not duplicate subscription plans on re-run', function (): void {
    $admin = User::factory()->admin()->create();
    $action = app(RunCatalogSeederAction::class);

    $action->execute(CatalogSeederKey::SubscriptionPlans, (int) $admin->id);
    $count = SubscriptionPlan::query()->count();

    $action->execute(CatalogSeederKey::SubscriptionPlans, (int) $admin->id);

    expect(SubscriptionPlan::query()->count())->toBe($count);
});
