<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Settings\Models\AdminSetting;
use App\Domains\Settings\Support\AdminSettingDefaults;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Filament\Physio\Pages\Subscription;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function physioSubscriptionTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

function setPhysioPlansPurchaseEnabled(bool $enabled): void
{
    $setting = AdminSetting::query()->find(1);

    if ($setting === null) {
        $setting = new AdminSetting;
        $setting->id = 1;
        $setting->fill(AdminSettingDefaults::defaults());
    }

    $setting->plans_purchase_enabled = $enabled;
    $setting->save();
}

it('allows a physio therapist to view paid subscription plans', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Professional')
        ->assertSee('Billing period')
        ->assertSee('Monthly')
        ->assertSee('Yearly')
        ->assertSee('Switch to Professional')
        ->assertDontSee('Save ')
        ->assertSee('Confirm subscription')
        ->assertSee('Before you confirm')
        ->assertSee('Your new plan starts today')
        ->assertSee('Demo checkout completes instantly')
        ->assertDontSee('cancelled immediately')
        ->assertDontSee('Free Tier');
});

it('explicitly excludes the admin-assigned free trial from physio subscription previews', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional Trial Guard Plan',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Trial',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_12_month' => false,
        'duration_days' => 3,
        'is_free_trial' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: false,
    );

    expect(collect($payload['plans'])->pluck('name')->all())
        ->toBe(['Professional Trial Guard Plan']);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Professional Trial Guard Plan')
        ->assertDontSee('Free Trial');
});

it('hides only the purchase storefront when plans purchasing is disabled', function (): void {
    setPhysioPlansPurchaseEnabled(false);

    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->addDays(25),
    ]);

    $currentPlan = SubscriptionPlan::factory()->create([
        'name' => 'Current Banner Plan',
        'price' => 0.0,
        'is_active' => false,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Hidden Storefront Plan',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $currentPlan->id,
        'duration' => 1,
        'total_price' => 0.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Current plan')
        ->assertSee('Current Banner Plan')
        ->assertSee('Storage')
        ->assertSee('Patients')
        ->assertSee('Subscription history')
        ->assertSee('Cancel subscription')
        ->assertSee('Confirm cancellation')
        ->assertDontSeeHtml('plans-view-mode__billing-bar')
        ->assertDontSee('Select billing months')
        ->assertDontSee('Hidden Storefront Plan')
        ->assertDontSeeHtml('plans-view-mode__subscribe-btn')
        ->assertDontSee('Confirm subscription')
        ->assertDontSee('Thank you!');
});

it('shows unavailable copy instead of choose-a-plan copy when purchasing is disabled and no plan is active', function (): void {
    setPhysioPlansPurchaseEnabled(false);

    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Unavailable Copy Plan',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('No active plan')
        ->assertSee('Plan changes are unavailable right now')
        ->assertDontSee('Choose a plan to unlock')
        ->assertDontSee('Unavailable Copy Plan')
        ->assertDontSeeHtml('plans-view-mode__billing-bar')
        ->assertDontSee('Select billing months')
        ->assertDontSeeHtml('plans-view-mode__subscribe-btn');
});

it('uses monthly equivalent display labels for annual pricing in the preview payload', function (): void {
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Annual Rounded',
        'price' => 15.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_12_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 15,
        'is_active' => true,
        'expiry_date' => now()->addMonth(),
        'has_1_month' => false,
        'has_12_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: true,
    );

    $plan = collect($payload['plans'])->firstWhere('name', 'Annual Rounded');

    expect($plan['periods']['12']['base_total_label'])->toBe('$180')
        ->and($plan['periods']['12']['base_display_label'])->toBe('$15')
        ->and($plan['periods']['12']['discounted_total_label'])->toBe('$153')
        ->and($plan['periods']['12']['discounted_display_label'])->toBe('$13')
        ->and($plan['periods']['12']['supporting_price_label'])->toBe('billed annually · $153')
        ->and($plan['periods']['1']['supporting_price_label'])->toBe('');

    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Save 15%')
        ->assertSee('Switch to Annual Rounded')
        ->assertSee('billed yearly');
});

it('excludes zero-price plans from the physio preview payload', function (): void {
    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    SubscriptionPlan::factory()->create([
        'name' => 'Growth',
        'price' => 30.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: true,
    );

    $names = collect($payload['plans'])->pluck('name')->all();

    expect($names)->toBe(['Growth']);
});

it('does not expose another therapist subscription history on the subscription page', function (): void {
    $user = physioSubscriptionTherapist();
    $otherUser = physioSubscriptionTherapist();
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Private Other Plan',
        'price' => 0,
        'is_active' => false,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $otherUser->id,
        'plan_id' => $plan->id,
        'total_price' => 999.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Subscription history')
        ->assertSee('No subscription history yet')
        ->assertDontSee('$999');
});

it('renders the 30-day new-patient stat without loading a chart', function (): void {
    Carbon::setTestNow('2026-04-10 12:00:00');

    $user = physioSubscriptionTherapist();

    Patient::factory()->create([
        'therapist_id' => $user->id,
        'created_at' => Carbon::parse('2026-04-09 10:00:00'),
    ]);

    $fileUsage = FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'scan.pdf',
        'file_size' => 1024 * 1024,
        'file_path' => 'patients/1/scan.pdf',
    ]);
    $fileUsage->forceFill([
        'created_at' => Carbon::parse('2026-04-09 11:00:00'),
        'updated_at' => Carbon::parse('2026-04-09 11:00:00'),
    ])->saveQuietly();

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('1')
        ->assertSee('new patient in the last 30 days')
        ->assertSee('Storage')
        ->assertDontSeeHtml('physio-usage-patients-chart')
        ->assertDontSeeHtml('physio-usage-trends-payload')
        ->assertDontSeeHtml('data-subscription-chartjs')
        ->assertSet('usageTrends.patients.has_data', true)
        ->assertSet('usageTrends.storage.has_data', true);

    Carbon::setTestNow();
});

it('shows plan and extra patient capacity without changing the effective limit', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'max_patients' => 620,
        'subscription_ends_at' => now()->addDays(20),
    ]);
    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Capacity Plan',
        'max_patients' => 500,
        'is_active' => true,
    ]);
    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
    ]);
    QuotaLimit::factory()->create([
        'therapist_id' => $user->id,
        'type' => 'patients',
        'number' => 120,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('0 / 620')
        ->assertSee('500 plan + 120 extra')
        ->assertSet('patientCapacity.base', 500)
        ->assertSet('patientCapacity.extra', 120)
        ->assertSet('patientCapacity.effective', 620);
});
