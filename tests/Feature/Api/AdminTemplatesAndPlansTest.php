<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Templates\Models\Template;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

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

it('names the template type and lengths in validation messages', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/templates', [
            'owner_type' => 'admin',
            'name' => str_repeat('a', 256),
            'desc' => str_repeat('b', 5001),
            'type' => 'nonsense',
            'applies_to_case' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Template name may not exceed 255 characters.')
        ->assertJsonPath('errors.desc.0', 'Description may not exceed 5000 characters.')
        ->assertJsonPath('errors.type.0', 'Invalid template type.');
});

it('creates a template with builder fields and without them', function (): void {
    $admin = User::factory()->admin()->create();
    $payload = ['owner_type' => 'admin', 'name' => 'With fields', 'desc' => 'Has questions', 'type' => 'custom', 'applies_to_case' => true, 'applies_to_session' => false];

    $this->actingAs($admin)->postJson('/api/admin/templates', $payload)->assertCreated();
    expect(Template::query()->whereRaw('lower(name) = ?', ['with fields'])->withCount('fields')->first()?->fields_count)->toBe(0);

    $this->postJson('/api/admin/templates', [...$payload, 'name' => 'Asked questions', 'fields' => [
        ['label' => 'Pain level', 'type' => 'text', 'required' => true],
    ]])->assertCreated();
    expect(Template::query()->whereRaw('lower(name) = ?', ['asked questions'])->withCount('fields')->first()?->fields_count)->toBe(1);

    $this->postJson('/api/admin/templates', [...$payload, 'name' => 'Bad questions', 'fields' => [
        ['label' => '', 'type' => 'text'],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['newTemplate_fields.0.label']);
});

it('rejects a nested array as a builder field label', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson('/api/admin/templates', [
        'owner_type' => 'admin', 'name' => 'Nested label', 'desc' => 'Has questions', 'type' => 'custom', 'applies_to_case' => true, 'applies_to_session' => false,
        'fields' => [['label' => ['nested'], 'type' => 'text']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['fields.0.label']);
});

it('sends the field builder setup with the template options', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/templates/options')
        ->assertOk()
        ->assertJsonStructure(['data' => ['types', 'therapists', 'field_builder' => ['empty_field', 'type_options', 'option_types', 'scale_type', 'section_type', 'scale_min', 'scale_max']]]);
});

it('cuts a long template description to 160 characters on the card', function (): void {
    $admin = User::factory()->admin()->create();
    Template::query()->create(['user_id' => $admin->id, 'name' => 'Long one', 'desc' => str_repeat('word ', 80), 'type' => 'custom', 'status' => 'published', 'applies_to_case' => true, 'applies_to_session' => false, 'is_default' => true]);

    $this->actingAs($admin)
        ->getJson('/api/admin/templates')
        ->assertOk()
        ->assertJsonPath('data.0.edit.desc', str_repeat('word ', 80));
    expect($this->getJson('/api/admin/templates')->json('data.0.desc'))->toBe(Str::limit(str_repeat('word ', 80), 160));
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
    config(['subscriptions.addons_purchasable' => true]);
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
            'meta' => ['has_any', 'feature_catalog' => ['metrics' => [['key', 'label']], 'dependency_pairs', 'defaults' => ['automation_enabled', 'analytics_exports_enabled', 'document_exports_enabled', 'analytics_metrics']]],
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

it('names plan fields the way the filament form did in validation messages', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/subscription-plans', [
            'name' => 'Clinic', 'price' => 20, 'max_patients' => 10, 'max_storage_gb' => 101,
            'has_1_month' => true, 'duration_days' => 2000,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.max_storage_gb.0', 'The max storage (GB) field must not be greater than 100.')
        ->assertJsonPath('errors.duration_days.0', 'Duration in days cannot exceed 1000.');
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

it('hides the add-ons until they can be bought', function (): void {
    App\Domains\Subscriptions\Addons\Models\AddonCatalog::query()->create(['name' => 'AI chat', 'addon_key' => 'hidden_addon', 'price' => 5, 'is_active' => true]);

    $this->actingAs(App\Domains\Users\Models\User::factory()->admin()->create())
        ->getJson('/api/admin/subscription-plans')
        ->assertOk()
        ->assertJsonPath('addons', []);
});
