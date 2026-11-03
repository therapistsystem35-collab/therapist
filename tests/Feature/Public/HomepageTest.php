<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use Illuminate\Support\Facades\DB;

/*
| /{locale}/home is a React page (SitePage, Track B). This run uses FakeRenderer: the plans and
| waiting-list data are checked in the props Laravel sends; the copy and markup are checked
| against real HTML in tests/Feature/Site/MarketingPagesRenderTest.php (renderer group).
*/

/**
 * @return list<array<string, mixed>>
 */
function homeRenderedPlans(): array
{
    $plans = null;
    app(IRenderer::class)->assertRendered('marketing.home', function (array $props) use (&$plans): bool {
        $plans = $props['plans']['plans'];

        return true;
    });

    return $plans ?? [];
}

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

    $this->get('/en/home')
        ->assertOk()
        ->assertDontSee('Hidden Admin Plan');

    expect(array_column(homeRenderedPlans(), 'name'))->toBe(['Alpha Practice Plan', 'Zulu Practice Plan', 'Conversation Plan']);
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
        'has_12_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertDontSee('max_patients')
        ->assertDontSee('max_storage_mb')
        ->assertDontSee('A plan configured by the TheraLink team.');

    $plan = homeRenderedPlans()[0];

    expect($plan['name'])->toBe('Active Care Plan')
        ->and($plan['periods']['1']['price'])->toBe('$25')
        ->and(array_keys($plan['periods']))->toBe([1, 12])
        ->and($plan['maxPatients'])->toBe(80)
        ->and($plan['storage'])->toBe('2.0 GB')
        ->and(array_keys($plan))->toBe(['id', 'name', 'recommended', 'contactOnly', 'tier', 'maxPatients', 'storage', 'periods']);
});

it('does not render plan descriptions on public plan cards', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Detailed Care Plan',
        'price' => 25,
        'desc' => 'Detailed setup support for growing physiotherapy teams.',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('Detailed Care Plan')
        ->assertDontSee('View more')
        ->assertDontSee('Detailed setup support for growing physiotherapy teams.');
});

it('uses contact us instead of invented pricing for a zero-price plan', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Conversation Plan',
        'price' => 0,
        'desc' => null,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('Conversation Plan')
        ->assertDontSee('$0');

    expect(homeRenderedPlans()[0])->toMatchArray(['contactOnly' => true, 'periods' => []]);
});

it('excludes the admin-assigned free trial from public plan previews', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Visible Care Plan',
        'price' => 25,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(activeOnly: true);

    expect(collect($payload['plans'])->pluck('name')->all())
        ->toBe(['Visible Care Plan']);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('Visible Care Plan')
        ->assertDontSee('Free Trial');
});

it('marks the Starter and Basic tiers so the cards list their features', function (): void {
    SubscriptionPlan::factory()->create(['name' => 'Starter', 'price' => 15, 'is_active' => true, 'has_1_month' => true]);
    SubscriptionPlan::factory()->create(['name' => 'Basic', 'price' => 30, 'is_active' => true, 'has_1_month' => true]);

    $this->get('/en/home')->assertOk();

    expect(array_column(homeRenderedPlans(), 'tier', 'name'))->toBe(['Starter' => 'starter', 'Basic' => 'basic'])
        ->and(array_column(homeRenderedPlans(), 'recommended', 'name'))->toBe(['Starter' => false, 'Basic' => true]);
});

it('shows only the currently valid Admin-managed discount for a plan', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Discounted Care Plan',
        'price' => 40,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'expiry_date' => now()->addWeek(),
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 90,
        'is_active' => false,
        'expiry_date' => now()->addWeek(),
        'has_1_month' => true,
        'has_12_month' => false,
    ]);

    $this->get('/en/home')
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

    $this->get('/en/home')
        ->assertOk()
        ->assertDontSee('Unavailable Plan');

    expect(homeRenderedPlans())->toBe([]);
});

it('sends admin-entered plan names as plain text and never the description', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Plan <b>Bold</b>',
        'desc' => '<script>alert(1)</script>',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')->assertOk();

    expect(homeRenderedPlans()[0]['name'])->toBe('Plan <b>Bold</b>')
        ->and(homeRenderedPlans()[0])->not->toHaveKey('desc');
});

it('reflects plan activation changes on the next request without stale results', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Fresh Admin Plan',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')->assertOk()->assertSee('Fresh Admin Plan');

    $plan->update(['is_active' => false]);

    $this->get('/en/home')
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

it('re-renders the cached home page when the plans change', function (): void {
    SubscriptionPlan::factory()->create(['name' => 'First Cached Plan', 'is_active' => true, 'has_1_month' => true]);

    $this->get('/en/home')->assertOk()->assertSee('First Cached Plan');
    $this->get('/en/home')->assertOk()->assertSee('First Cached Plan');

    SubscriptionPlan::factory()->create(['name' => 'Second Cached Plan', 'is_active' => true, 'has_1_month' => true]);

    $this->get('/en/home')->assertOk()->assertSee('Second Cached Plan');

    expect(array_column(homeRenderedPlans(), 'name'))->toContain('Second Cached Plan');
});

it('serves the waiting-list phone countries as public cacheable json', function (): void {
    $response = $this->getJson(route('waiting-list.phone-countries'))->assertOk();

    expect($response->json('data'))->not->toBeEmpty()
        ->and($response->json('data.0'))->toHaveKeys(['iso', 'name', 'dial', 'flag'])
        ->and((string) $response->headers->get('Cache-Control'))->toContain('public');
});

it('keeps public pages available without authentication', function (string $uri): void {
    $this->get($uri)->assertOk();
})->with([
    '/en/home',
    '/en/about',
    '/en/policies',
    '/en/contact',
]);

it('redirects the site root to the english public home page', function (): void {
    $this->get('/')->assertRedirect('/en/home')->assertStatus(302);
});
