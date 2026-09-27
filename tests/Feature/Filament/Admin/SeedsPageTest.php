<?php

declare(strict_types=1);

use App\Core\Seeds\Enums\CatalogSeederKey;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Templates\Models\Template;
use App\Domains\Templates\Support\PhysicalExamSystemTemplates;
use App\Domains\Users\Models\User;
use App\Filament\Admin\Pages\Seeds;
use Database\Seeders\SubscriptionPlanSeeder;
use Livewire\Livewire;

it('mounts for an admin and exposes the catalog', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Seeds::class)
        ->assertSuccessful()
        ->assertSee('Seeds')
        ->assertSee('Seed subscription plans')
        ->assertSee('Seed ROM templates')
        ->assertSee('Seed admin accounts');
});

it('runs the subscription plans catalog seeder from the page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Seeds::class)
        ->call('runCatalogSeeder', CatalogSeederKey::SubscriptionPlans->value)
        ->assertHasNoErrors();

    expect(SubscriptionPlan::query()->where('name', 'Starter')->exists())->toBeTrue()
        ->and(SubscriptionPlan::query()->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)->exists())->toBeTrue();
});

it('runs the physical exam templates catalog seeder from the page', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Seeds::class)
        ->call('runCatalogSeeder', CatalogSeederKey::PhysicalExamTemplates->value)
        ->assertHasNoErrors();

    expect(Template::query()->whereIn('name', PhysicalExamSystemTemplates::names())->count())->toBe(3);
});

it('runs the admin accounts catalog seeder from the page', function (): void {
    $admin = User::factory()->admin()->create([
        'email' => 'seeds-page-actor@example.com',
    ]);
    $this->actingAs($admin);

    Livewire::test(Seeds::class)
        ->call('runCatalogSeeder', CatalogSeederKey::AdminAccounts->value)
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'admin@example.com')->exists())->toBeTrue();
});

it('rejects an unknown catalog seeder key', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(Seeds::class)
        ->call('runCatalogSeeder', 'not_a_real_seeder')
        ->assertHasErrors(['key']);
});

it('forbids therapists from mounting the seeds page', function (): void {
    $therapist = User::factory()->therapist()->create();
    $this->actingAs($therapist);

    Livewire::test(Seeds::class)
        ->assertForbidden();
});
