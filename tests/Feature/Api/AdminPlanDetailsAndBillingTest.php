<?php

declare(strict_types=1);

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Payment;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\AdminBillingService;
use App\Domains\Users\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
    cache()->forget(AdminBillingService::STATS_GLOBAL_CACHE_KEY);
});

it('shows a plan for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Clinic plus']);

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id)).'/details')
        ->assertOk()
        ->assertJsonPath('data.name', 'Clinic plus')
        ->assertJsonPath('data.can_delete', true);

    expect($response->json('data.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.id')))->toBe((int) $plan->id)
        ->and($response->json('data.edit'))->not->toHaveKey('id');
});

it('answers plan details in the shape the page reads', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['price' => 40, 'max_storage_mb' => 512, 'has_1_month' => true, 'has_12_month' => true]);
    Subscription::factory()->create(['plan_id' => $plan->id, 'total_price' => 40]);
    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => 'percentage',
        'discount_value' => 12.5,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id)).'/details')
        ->assertOk()
        ->assertJsonStructure(['data' => [
            'id', 'name', 'price_label', 'is_active', 'max_patients', 'storage_label', 'billing_periods', 'desc', 'can_delete', 'edit',
            'subscriptions' => [['therapist_name', 'therapist_email', 'plan_name', 'total_price', 'discount', 'created_at', 'cancelled_at', 'notes']],
            'discounts' => [['id', 'type', 'type_label', 'value', 'is_active', 'status_label', 'billing_periods', 'expiry_date', 'is_expired', 'created_at']],
            'meta' => ['discount_total', 'has_active_discount', 'discount_types' => [['value', 'label']], 'subscriptions' => ['total', 'per_page', 'current_page', 'has_more']],
        ]])
        ->assertJsonPath('data.price_label', '$40')
        ->assertJsonPath('data.storage_label', '512 MB')
        ->assertJsonPath('data.can_delete', false)
        ->assertJsonPath('data.subscriptions.0.total_price', '$40')
        ->assertJsonPath('data.discounts.0.value', '12.5%')
        ->assertJsonPath('data.discounts.0.billing_periods', '1 month')
        ->assertJsonPath('data.meta.discount_total', 1)
        ->assertJsonPath('data.meta.has_active_discount', true)
        ->assertJsonPath('data.meta.subscriptions.total', 1);
});

it('refuses plan details to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $plan = SubscriptionPlan::factory()->create();

    $this->actingAs($therapist)
        ->getJson('/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id)).'/details')
        ->assertForbidden();
});

it('rejects a discount with no value', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create();

    $this->actingAs($admin)
        ->postJson('/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id)).'/discounts', [
            'discount_type' => 'percentage',
            'has_1_month' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['discount_value']);
});

it('refuses to delete a plan that still has subscriptions', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create();
    Subscription::factory()->create(['plan_id' => $plan->id]);

    $this->actingAs($admin)
        ->deleteJson('/api/admin/subscription-plans/'.rawurlencode(EncryptedId::encode((int) $plan->id)))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['plan']);
});

it('lists billing payments for an admin and hides numeric ids', function (): void {
    $admin = User::factory()->admin()->create();
    $payment = Payment::factory()->create();

    $response = $this->actingAs($admin)
        ->getJson('/api/admin/billing')
        ->assertOk()
        ->assertJsonPath('stats.paid_count', 1);

    expect($response->json('data.0.id'))->toBeString()
        ->and(EncryptedId::decode($response->json('data.0.id')))->toBe((int) $payment->id)
        ->and($response->json('data.0'))->not->toHaveKey('therapist_profile_id');
});

it('rejects a negative payment amount', function (): void {
    $admin = User::factory()->admin()->create();
    $payment = Payment::factory()->create();

    $this->actingAs($admin)
        ->putJson('/api/admin/billing/payments/'.rawurlencode(EncryptedId::encode((int) $payment->id)), [
            'amount' => -1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);
});

it('redirects plan details and billing to the react preview', function (): void {
    config(['theralink.react_preview' => true]);
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create();

    $details = $this->actingAs($admin)
        ->get('/admin-dashboard/plan-details?plan_id='.$plan->id);

    $details->assertRedirect();
    $target = (string) $details->headers->get('Location');
    expect(parse_url($target, PHP_URL_PATH))->toBe('/admin-dashboard/plan-details');
    parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
    expect(EncryptedId::decode((string) $query['plan_id']))->toBe((int) $plan->id);

    $this->actingAs($admin)
        ->get('/admin-dashboard/billing')
        ->assertOk()
        ->assertSee('id="root"', false);
});
