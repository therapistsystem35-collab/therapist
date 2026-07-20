<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use Illuminate\Support\Facades\DB;

it('shows only active plans in tier display order', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Zulu Practice Plan',
        'price' => 40,
        'is_active' => true,
        'has_1_month' => true,
    ]);
    SubscriptionPlan::factory()->inactive()->create([
        'name' => 'Hidden Admin Plan',
        'has_1_month' => true,
    ]);
    SubscriptionPlan::factory()->create([
        'name' => 'Alpha Practice Plan',
        'price' => 10,
        'is_active' => true,
        'has_1_month' => true,
    ]);
    SubscriptionPlan::factory()->create([
        'name' => 'Conversation Plan',
        'price' => 0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertSee('Plans designed around the way your practice works.')
        ->assertSeeInOrder(['Alpha Practice Plan', 'Zulu Practice Plan', 'Conversation Plan'])
        ->assertDontSee('Hidden Admin Plan');
});

it('renders real pricing periods and public limits without exposing internal fields', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Active Care Plan',
        'price' => 25,
        'max_patients' => 80,
        'max_storage_mb' => 2048,
        'desc' => 'A plan configured by the TheraLink team.',
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertSee('Active Care Plan')
        ->assertSee('$25')
        ->assertSee('Billing period')
        ->assertSee('1 mo')
        ->assertSee('3 mo')
        ->assertSee('Up to 80 patients')
        ->assertSee('2.0 GB')
        ->assertDontSee('max_patients')
        ->assertDontSee('max_storage_mb');
});

it('uses contact us instead of invented pricing for a zero-price plan', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Conversation Plan',
        'price' => 0,
        'desc' => null,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertSee('Conversation Plan')
        ->assertSee('Custom-built for clinics')
        ->assertSee('Contact us')
        ->assertSee('Patient capacity tailored to your clinic')
        ->assertSee('Storage scaled to your needs')
        ->assertDontSee('Up to 100 patients')
        ->assertDontSee('$0');
});

it('shows only the currently valid Admin-managed discount for a plan', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Discounted Care Plan',
        'price' => 40,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'expiry_date' => now()->addWeek(),
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 90,
        'is_active' => false,
        'expiry_date' => now()->addWeek(),
        'has_1_month' => true,
        'has_3_month' => false,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertSee('10% off')
        ->assertSee('Valid until')
        ->assertDontSee('90% off');
});

it('omits the complete plans section when no active plans exist', function (): void {
    SubscriptionPlan::factory()->inactive()->create([
        'name' => 'Unavailable Plan',
        'has_1_month' => true,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertDontSee('Plans designed around the way your practice works.')
        ->assertDontSee('id="plans"', false)
        ->assertSee('Bring your therapy practice workflow into one clear space.');
});

it('escapes admin-entered plan names and descriptions', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Plan <b>Bold</b>',
        'desc' => '<script>alert(1)</script>',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/home')
        ->assertOk()
        ->assertSee('Plan &lt;b&gt;Bold&lt;/b&gt;', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>Bold</b>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('reflects plan activation changes on the next request without stale results', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Fresh Admin Plan',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/home')->assertOk()->assertSee('Fresh Admin Plan');

    $plan->update(['is_active' => false]);

    $this->get('/home')
        ->assertOk()
        ->assertDontSee('Fresh Admin Plan')
        ->assertDontSee('Plans designed around the way your practice works.');
});

it('loads public plan previews in a fixed number of queries', function (): void {
    foreach (['Alpha', 'Bravo', 'Charlie'] as $name) {
        $plan = SubscriptionPlan::factory()->create([
            'name' => $name.' Query Plan',
            'is_active' => true,
            'has_1_month' => true,
        ]);

        DiscountSubscriptionPlan::query()->create([
            'subscription_plan_id' => $plan->id,
            'discount_type' => DiscountType::Percentage,
            'discount_value' => 5,
            'is_active' => true,
            'has_1_month' => true,
            'has_3_month' => false,
            'has_6_month' => false,
            'has_12_month' => false,
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(activeOnly: true);
        $queries = DB::getQueryLog();
    } finally {
        DB::disableQueryLog();
    }

    expect($payload['plans'])->toHaveCount(3)
        ->and($queries)->toHaveCount(4);
});

it('positions TheraLink for therapy practices with transparent physiotherapy-first availability', function (): void {
    $this->get('/home')
        ->assertOk()
        ->assertSee('For modern therapy practices')
        ->assertSee('Launching first with physiotherapy, with more therapy disciplines to follow.')
        ->assertSee('The platform is designed to expand across therapy disciplines as additional modules become available.')
        ->assertDontSee('Practice use cases')
        ->assertDontSee('Solo therapist')
        ->assertDontSee('Start free trial')
        ->assertDontSee('Register')
        ->assertDontSee('Create account')
        ->assertDontSee('Buy now');
});

it('keeps public pages available without authentication', function (string $uri): void {
    $this->get($uri)->assertOk();
})->with([
    '/home',
    '/about',
    '/policies',
    '/contact',
]);
