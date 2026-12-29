<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\RateLimiter;

it('lists the catalog and runs the subscription plans seeder', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/seeds')
        ->assertOk()
        ->assertJsonStructure(['data' => [['key', 'label', 'description', 'confirm_title', 'confirm_body', 'button_label']]])
        ->assertJsonPath('data.0.key', 'subscription_plans')
        ->assertJsonPath('data.1.key', 'free_trial_plan')
        ->assertJsonPath('data.2.key', 'physical_exam_templates')
        ->assertJsonPath('data.3.key', 'admin_accounts');

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'subscription_plans'])
        ->assertOk()
        ->assertExactJson(['data' => ['seeded' => 'subscription_plans']]);

    expect(SubscriptionPlan::query()->where('name', 'Starter')->exists())->toBeTrue()
        ->and(SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->exists())->toBeTrue();
});

it('runs the free pilot seeder without overwriting an existing free trial plan', function (): void {
    $admin = User::factory()->admin()->create();
    $existing = SubscriptionPlan::factory()->create([
        'name' => SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME,
        'price' => 0,
        'max_patients' => 40,
        'is_free_trial' => true,
    ]);

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'free_trial_plan'])
        ->assertOk()
        ->assertExactJson(['data' => ['seeded' => 'free_trial_plan']]);

    expect($existing->refresh()->max_patients)->toBe(40)
        ->and(SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->count())->toBe(1);
});

it('rejects an unknown catalog key', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'drop_tables'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['key']);
});

it('rejects a missing catalog key', function (): void {
    $this->actingAs(User::factory()->admin()->create())
        ->postJson('/api/admin/seeds', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['key']);
});

it('answers 429 once an admin runs seeders too often', function (): void {
    $admin = User::factory()->admin()->create();
    for ($i = 0; $i < 10; $i++) {
        RateLimiter::hit('admin-catalog-seeder:'.$admin->id, 60);
    }

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'subscription_plans'])
        ->assertTooManyRequests()
        ->assertJsonPath('message', 'Too many seed runs. Please wait a minute and try again.');
});

it('forbids a therapist from the seeds api', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)->getJson('/api/admin/seeds')->assertForbidden();
    $this->actingAs($therapist)->postJson('/api/admin/seeds', ['key' => 'subscription_plans'])->assertForbidden();
});

it('sends the seeds page to the React shell while the preview is on', function (): void {
    config(['theralink.react_preview' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin-dashboard/seeds')
        ->assertOk()->assertSee('id="root"', false);
});
