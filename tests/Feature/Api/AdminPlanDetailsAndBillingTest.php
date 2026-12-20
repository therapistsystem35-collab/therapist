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

it('opens plan details for the plain id filament linked with', function (): void {
    $admin = User::factory()->admin()->create();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Legacy link']);

    $this->actingAs($admin)
        ->getJson('/api/admin/subscription-plans/'.$plan->id.'/details')
        ->assertOk()
        ->assertJsonPath('data.name', 'Legacy link')
        ->assertJsonStructure(['data' => ['meta' => ['feature_catalog' => ['metrics', 'dependency_pairs', 'defaults']]]]);

    $this->actingAs($admin)->getJson('/api/admin/subscription-plans/999999/details')->assertNotFound();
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

it('loads the billing table with the empty search the page sends on first load', function (): void {
    $admin = User::factory()->admin()->create();
    Payment::factory()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/billing?page=1&search=&status=all&plan=all&order=newest')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('answers the billing table in the shape the page reads', function (): void {
    $admin = User::factory()->admin()->create();
    Payment::factory()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/billing?status=all&order=oldest&page=1')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [[
                'id', 'therapist_id', 'therapist_name', 'therapist_name_title', 'therapist_name_full', 'therapist_email',
                'therapist_email_title', 'therapist_initials', 'plan_name', 'plan_name_title', 'plan_name_full', 'amount',
                'amount_raw', 'currency', 'status_label', 'status_variant', 'billing_date', 'invoice_number', 'invoice_number_title',
            ]],
            'stats' => ['total_paid_formatted', 'paid_count', 'failed_count', 'outstanding_count'],
            'meta' => ['total', 'per_page', 'current_page', 'has_more', 'unfiltered'],
            'plans' => [['id', 'name']],
        ])
        ->assertJsonPath('meta.unfiltered', 1);
});

it('refuses billing to a therapist', function (): void {
    $therapist = User::factory()->therapist()->create();
    $payment = Payment::factory()->create();

    $this->actingAs($therapist)->getJson('/api/admin/billing')->assertForbidden();
    $this->putJson('/api/admin/billing/payments/'.rawurlencode(EncryptedId::encode((int) $payment->id)), ['amount' => 5])
        ->assertForbidden();
});

it('rejects an unknown billing status filter', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/admin/billing?status=lost')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);
});

it('updates a payment amount', function (): void {
    $admin = User::factory()->admin()->create();
    $payment = Payment::factory()->create(['amount' => 10]);

    $this->actingAs($admin)
        ->putJson('/api/admin/billing/payments/'.rawurlencode(EncryptedId::encode((int) $payment->id)), ['amount' => '12.50'])
        ->assertOk()
        ->assertExactJson(['data' => ['updated' => true]]);

    expect((float) $payment->refresh()->amount)->toBe(12.5);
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
