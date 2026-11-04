<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('lists default templates for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $template = Template::query()->create([
        'user_id' => $admin->id,
        'name' => 'Intake',
        'desc' => 'First visit',
        'type' => 'custom',
        'applies_to_case' => true,
        'applies_to_session' => false,
        'is_default' => true,
    ]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/templates')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Intake')
        ->assertJsonPath('data.0.owner_label', $admin->fullName().' (Admin)');

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $template->id)
        ->and($response->json('data.0'))->not->toHaveKey('user_id');
});

it('refuses the template library to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/templates')
        ->assertForbidden();
});

it('rejects a template create with no name', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/templates', [
            'owner_type' => 'admin',
            'desc' => 'Missing a name',
            'type' => 'custom',
            'applies_to_case' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('lists subscription plans for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Clinic']);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Clinic')
        ->assertJsonPath('meta.has_any', true);

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $plan->id)
        ->and($response->json('data.0'))->not->toHaveKey('plan_id');
});

it('answers the subscription plan list in the shape the page reads', function (): void {
    $admin = User::factory()->admin()->create();
    SubscriptionPlan::factory()->create(['name' => 'Clinic', 'price' => 49, 'max_storage_mb' => 1536]);
    AddonCatalog::query()->create(['addon_key' => 'shape_test_addon', 'name' => 'Shape add-on', 'price' => 9.5, 'is_active' => true]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [['id', 'name', 'desc', 'price_label', 'storage_label', 'max_patients', 'is_active', 'has_1_month', 'has_12_month',
                'edit' => ['name', 'price', 'max_patients', 'max_storage_gb', 'desc', 'is_active', 'has_1_month', 'has_12_month', 'duration_days', 'features'],
            ]],
            'meta' => ['has_any'],
            'addons' => [['id', 'name', 'addon_key', 'is_active', 'price', 'price_label']],
        ])
        ->assertJsonPath('data.0.price_label', '$49')
        ->assertJsonPath('data.0.storage_label', '1.5 GB');

    $addon = collect($response->json('addons'))->firstWhere('addon_key', 'shape_test_addon');

    expect($addon['price_label'])->toBe('$9.50')
        ->and($response->json('data.0.edit'))->not->toHaveKey('id');
});

it('answers 404 for an add-on that does not exist', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->putJson('/api/admin/subscription-plans/addons/'.rawurlencode(EncryptedId::encode(999999)), ['price' => 5, 'is_active' => true])
        ->assertNotFound();
});

it('previews active plans with encrypted ids', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Preview tier', 'is_active' => true]);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans/preview')
        ->assertOk()
        ->assertJsonPath('data.plans.0.name', 'Preview tier')
        ->assertJsonStructure(['data' => ['periods', 'plans' => [['id', 'name', 'desc', 'monthly_price_label', 'max_patients', 'max_storage_label', 'periods']]]]);

    expect(EncryptedId::decode($response->json('data.plans.0.id')))->toBe((int) $plan->id);
});

it('refuses subscription plans to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/subscription-plans')
        ->assertForbidden();
});

it('rejects a plan create with no billing period', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/subscription-plans', [
            'name' => 'Orphan',
            'price' => 20,
            'max_patients' => 10,
            'max_storage_gb' => 1,
            'has_1_month' => false,
            'has_12_month' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['has_12_month']);
});

it('redirects the template and plan pages to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin-dashboard/templates')
        ->assertOk()->assertSee('id="root"', false);

    $this->actingAs($admin)
        ->get('/admin-dashboard/subscription-plans')
        ->assertOk()->assertSee('id="root"', false);

    $this->actingAs($admin)
        ->get('/admin-dashboard/subscription-plans/view-mode')
        ->assertOk()->assertSee('id="root"', false);
});
