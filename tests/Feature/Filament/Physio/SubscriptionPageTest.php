<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Services\SubscriptionPlanPreviewService;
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

it('allows a physio therapist to view paid subscription plans', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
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
        ->assertSee('Subscribe')
        ->assertSee('Confirm subscription')
        ->assertSee('Before you confirm')
        ->assertSee('Your new plan starts today')
        ->assertSee('Demo checkout completes instantly')
        ->assertDontSee('cancelled immediately')
        ->assertDontSee('Free Tier');
});

it('embeds plans and periods in alpine x-data for spa-safe pricing', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
    ]);

    $html = Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->html();

    expect($html)
        ->toContain('base_total_label')
        ->toContain('$49')
        ->not->toContain('window.physioSubscriptionPlansPayload?.plans')
        ->not->toContain('window.physioSubscriptionPlansPayload?.periods');
});

it('shows current plan banner and cancel footer when subscription is active', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->addDays(25),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Enterprise',
        'price' => 99.0,
        'max_patients' => 200,
        'max_storage_mb' => 10240,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 99.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Your registered plan')
        ->assertSee('Enterprise')
        ->assertSee('Last subscription recorded on')
        ->assertSee('Cancel subscription')
        ->assertSee('Access until')
        ->assertSee('Subscribe')
        ->assertSee('Before you confirm')
        ->assertSee('cancelled immediately')
        ->assertSee('will not carry over')
        ->assertSee('Patient and storage limits will update to match the new plan');
});

it('shows registered plan info when subscription is expired', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->subDays(3),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Legacy Plan',
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 49.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Your registered plan')
        ->assertSee('Legacy Plan')
        ->assertSee('Expired')
        ->assertSee('Subscribe')
        ->assertDontSee('You can cancel anytime');
});

it('shows registered plan name instead of manual extension in the banner', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->addDays(80),
    ]);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 99.0,
        'max_patients' => 50,
        'max_storage_mb' => 2048,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 3,
        'total_price' => 99.00,
    ]);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => null,
        'duration' => 0,
        'total_price' => 0,
        'plan_json' => [
            'type' => 'manual_extension',
            'days_added' => 1,
        ],
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Your registered plan')
        ->assertSee('Professional')
        ->assertSee('3 months')
        ->assertSee('$99');
});

it('shows active discount on plan cards when discount is valid and not expired', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Growth',
        'price' => 50.0,
        'is_active' => true,
        'has_1_month' => true,
        'has_3_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 10,
        'is_active' => true,
        'expiry_date' => now()->addWeek(),
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Growth')
        ->assertSee('Promo')
        ->assertSee('10% off');

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: true,
    );

    $growth = collect($payload['plans'])->firstWhere('name', 'Growth');

    expect($growth['active_discount']['periods_label'])->toBe('3 months');
});

it('does not show discount when discount is expired', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    $plan = SubscriptionPlan::factory()->create([
        'name' => 'Starter',
        'price' => 29.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    \App\Domains\Subscriptions\Models\DiscountSubscriptionPlan::query()->create([
        'subscription_plan_id' => $plan->id,
        'discount_type' => \App\Domains\Subscriptions\Enums\DiscountType::Percentage,
        'discount_value' => 15,
        'is_active' => true,
        'expiry_date' => now()->subDay(),
        'has_1_month' => true,
    ]);

    $payload = app(SubscriptionPlanPreviewService::class)->buildPreviewPayload(
        activeOnly: true,
        excludeZeroPrice: true,
    );

    $starter = collect($payload['plans'])->firstWhere('name', 'Starter');

    expect($starter['active_discount'])->toBeNull()
        ->and($starter['periods']['1']['has_discount'])->toBeFalse();

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Starter')
        ->assertDontSee('15% off');
});

it('shows subscribe buttons when subscription is not active', function (): void {
    $user = physioSubscriptionTherapist();
    $user->therapistProfile?->update([
        'subscription_ends_at' => now()->subDay(),
    ]);

    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Professional',
        'price' => 49.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Subscribe')
        ->assertDontSee('Your registered plan')
        ->assertDontSee('You can cancel anytime');
});

it('shows not offered state when plan does not support the default billing period', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Quarterly Only',
        'price' => 39.0,
        'is_active' => true,
        'has_1_month' => false,
        'has_3_month' => true,
        'has_6_month' => false,
        'has_12_month' => false,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Quarterly Only')
        ->assertSee('Not offered');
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

it('shows an empty state when only zero-price plans exist', function (): void {
    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    SubscriptionPlan::factory()->create([
        'name' => 'Free Tier',
        'price' => 0.0,
        'is_active' => true,
        'has_1_month' => true,
    ]);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('No plans available')
        ->assertDontSee('Free Tier');
});

it('renders subscription history section on the subscription page', function (): void {
    $user = physioSubscriptionTherapist();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Page History Plan']);

    \App\Domains\Subscriptions\Models\Subscription::factory()->create([
        'therapist_id' => $user->id,
        'plan_id' => $plan->id,
        'duration' => 1,
        'total_price' => 59.00,
    ]);

    $this->actingAs($user);

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Subscription history')
        ->assertSee('Past plan assignments and extensions recorded on your account.')
        ->assertSee('Page History Plan')
        ->assertSee('$59')
        ->assertSee('Active');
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
        ->assertSee('No subscription history yet.')
        ->assertDontSee('$999');
});

it('shows ai assistant add-on self-service on the subscription page when enabled', function (): void {
    config(['ai-assistant.enabled' => true]);

    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    Livewire::test(Subscription::class)
        ->assertSuccessful()
        ->assertSee('Add-ons')
        ->assertSee('Subscribe')
        ->call('purchaseAiAssistantAddon')
        ->assertNotified('AI Assistant active')
        ->assertDispatched('ai-assistant-access-changed')
        ->assertSee('Active');

    expect(app(\App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService::class)
        ->hasActiveAddon((int) $user->id, 'ai'))->toBeTrue();

    expect(\App\Domains\Subscriptions\Addons\Models\TherapistAddon::query()
        ->where('therapist_id', $user->id)
        ->where('status', \App\Domains\Subscriptions\Addons\Enums\AddonStatus::Active)
        ->exists())->toBeTrue();
});

it('cancels ai assistant add-on while keeping access until period end', function (): void {
    config(['ai-assistant.enabled' => true]);

    $user = physioSubscriptionTherapist();
    $this->actingAs($user);

    AddonCatalog::query()->updateOrCreate(
        ['addon_key' => 'ai'],
        ['name' => 'AI Assistant', 'price' => 15.00, 'is_active' => true],
    );

    Livewire::test(Subscription::class)
        ->call('purchaseAiAssistantAddon')
        ->call('cancelAiAssistantAddon')
        ->assertNotified('AI Assistant cancelled');

    $addon = \App\Domains\Subscriptions\Addons\Models\TherapistAddon::query()
        ->where('therapist_id', $user->id)
        ->firstOrFail();

    expect($addon->auto_renew)->toBeFalse()
        ->and($addon->cancelled_at)->not->toBeNull()
        ->and(app(\App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService::class)
            ->hasActiveAddon((int) $user->id, 'ai'))->toBeTrue();
});

it('renders usage trend chart payload on the subscription page', function (): void {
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
        ->assertSee('New patients · last 30 days')
        ->assertSee('Storage')
        ->assertSeeHtml('physio-usage-patients-chart')
        ->assertDontSeeHtml('physio-usage-storage-chart')
        ->assertSeeHtml('physio-usage-trends-payload')
        ->assertSet('usageTrends.patients.has_data', true)
        ->assertSet('usageTrends.storage.has_data', true);

    Carbon::setTestNow();
});
