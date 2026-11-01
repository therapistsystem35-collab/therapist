<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Users\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;

it('lists the catalog and runs the subscription plans seeder', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/seeds')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'subscription_plans')
        ->assertJsonPath('data.1.key', 'physical_exam_templates')
        ->assertJsonPath('data.2.key', 'admin_accounts');

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'subscription_plans'])
        ->assertOk()
        ->assertJsonPath('title', 'Subscription plans seeded successfully.');

    expect(SubscriptionPlan::query()->where('name', 'Starter')->exists())->toBeTrue()
        ->and(SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->exists())->toBeTrue();
});

it('rejects an unknown catalog key', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/seeds', ['key' => 'drop_tables'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['key']);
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
        ->assertRedirect('/next/admin-dashboard/seeds');
});
