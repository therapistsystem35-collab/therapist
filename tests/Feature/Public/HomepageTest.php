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

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('A plan for the size of your practice.')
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
        'has_12_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('Active Care Plan')
        ->assertSee('$25')
        ->assertSee('Billing period')
        ->assertSee('1 mo')
        ->assertSee('12 mo')
        ->assertSee('Up to 80 patients')
        ->assertSee('2.0 GB')
        ->assertDontSee('max_patients')
        ->assertDontSee('max_storage_mb');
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
        ->assertSee('Contact us')
        ->assertSee('Capacity and storage tailored to your clinic.')
        ->assertDontSee('Up to 100 patients')
        ->assertDontSee('$0');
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

it('shows a custom clinic contact card alongside active plans', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 15,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('tl-public-plans__card--custom', false)
        ->assertSee('For clinics')
        ->assertSee('Custom')
        ->assertSee('We design and build a TheraLink system around how your clinic works.')
        ->assertSee('Workflows tailored to your clinic')
        ->assertSee('Custom features and integrations')
        ->assertSee('Contact TheraLink about a custom clinic system', false);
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
        ->assertDontSee('A plan for the size of your practice.')
        ->assertDontSee('id="plans"', false)
        ->assertSee(__('marketing.hero.eyebrow_line_1'))
        ->assertSee(__('marketing.hero.eyebrow_line_2'));
});

it('escapes admin-entered plan names and does not render descriptions as html', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Plan <b>Bold</b>',
        'desc' => '<script>alert(1)</script>',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $this->get('/en/home')
        ->assertOk()
        ->assertSee('Plan &lt;b&gt;Bold&lt;/b&gt;', false)
        ->assertDontSee('<b>Bold</b>', false)
        ->assertDontSee('<script>alert(1)</script>', false);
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

it('closes the homepage with the clinical record section', function (): void {
    $this->get('/en/home')
        ->assertOk()
        ->assertSee('From scattered notes into one clinical record')
        ->assertSee('Scattered notes')
        ->assertSee('The visit starts to hold')
        ->assertSee('One patient record')
        ->assertSee('id="clinical-record"', false)
        ->assertSee('Ready when your practice is.')
        ->assertSee('Join the waiting list, or talk with us about setting up your clinic.')
        ->assertSee('Join waiting list')
        ->assertSee(route('public.home', ['locale' => 'en']).'#waiting-list', false)
        ->assertSee('Images/Logo-dashboards.svg', false)
        ->assertDontSee('Start today')
        ->assertDontSee('Sign up free')
        ->assertDontSee('Book a demo')
        ->assertDontSee('Start with a guided setup.')
        ->assertDontSee('Begin the enquiry');

    $this->get('/ar/home')
        ->assertOk()
        ->assertSee('من ملاحظات مبعثرة إلى ملف سريري واحد')
        ->assertSee('ملاحظات مبعثرة')
        ->assertSee('ملف مريض واحد')
        ->assertSee('جاهزون عندما تكون عيادتك جاهزة.')
        ->assertSee('انضم إلى قائمة الانتظار')
        ->assertDontSee('ابدأ اليوم')
        ->assertDontSee('سجّل مجاناً')
        ->assertDontSee('ابدأ بإعداد موجَّه.');
});

it('positions TheraLink for therapy practices with transparent physiotherapy-first availability', function (): void {
    $this->get('/en/home')
        ->assertOk()
        ->assertSee(__('marketing.hero.eyebrow_line_1'))
        ->assertSee(__('marketing.hero.eyebrow_line_2'))
        ->assertDontSee('Practice use cases')
        ->assertDontSee('Solo therapist')
        ->assertDontSee('Register')
        ->assertDontSee('Create account')
        ->assertDontSee('Buy now');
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
